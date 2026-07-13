<?php

declare(strict_types=1);

namespace vision\module\customitem;

use InvalidArgumentException;
use pocketmine\command\Command;
use pocketmine\color\Color;
use pocketmine\entity\effect\EffectInstance;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\item\Armor;
use pocketmine\item\Durable;
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\ListTag;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use RuntimeException;
use vision\command\CustomItemCommand;
use vision\module\AbstractModule;
use vision\module\ModuleContext;
use function array_keys;
use function ceil;
use function count;
use function in_array;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_numeric;
use function is_string;
use function max;
use function microtime;
use function min;
use function mt_rand;
use function str_replace;
use function sqrt;
use function strtolower;
use function trim;

final class CustomItemModule extends AbstractModule implements Listener{
	private const ITEM_ID_TAG = "vision_custom_item_id";
	private const ABILITY_TRIGGERS = ["use", "hit"];
	private const ABILITY_TYPES = ["lifesteal_strike", "frostbite_strike", "execute_strike", "shadow_dash", "gravity_well", "battlecry", "chain_strike", "fortify_burst"];

	private ?Command $command = null;

	/**
	 * @var array<string, mixed>
	 */
	private array $config = [];

	/**
	 * @var array<string, array<string, mixed>>
	 */
	private array $items = [];

	/**
	 * @var array<string, array<string, float>>
	 */
	private array $cooldowns = [];

	/**
	 * @var array<string, bool>
	 */
	private array $abilityLocks = [];

	protected function boot(ModuleContext $context) : void{
		$this->config = $context->getJsonResource("vision/modules/customitem.json");
		$this->loadItemDefinitions();
		$this->command = new CustomItemCommand($this, $this->config);
		$this->command->setPermission("vision.customitem.use");
		$context->getServer()->getCommandMap()->register("vision", $this->command);
		$context->getLogger()->info((string) ($this->config["messages"]["ready"] ?? "Custom item module ready"));
	}

	public function onDisable() : void{
		if($this->command !== null){
			$this->command->unregister($this->getContext()->getServer()->getCommandMap());
			$this->command = null;
		}

		$this->cooldowns = [];
		$this->abilityLocks = [];
	}

	/**
	 * @return list<string>
	 */
	public function getItemIds() : array{
		return array_keys($this->items);
	}

	public function giveCustomItem(Player $target, string $id, int $amount) : int{
		$normalizedId = strtolower(trim($id));
		$definition = $this->items[$normalizedId] ?? null;
		if($definition === null){
			throw new InvalidArgumentException((string) ($this->config["messages"]["unknown_item"] ?? "Unknown custom item id"));
		}

		if($amount < 1){
			throw new InvalidArgumentException((string) ($this->config["messages"]["amount_positive"] ?? "Amount must be at least 1"));
		}

		$given = 0;
		$remaining = $amount;
		$prototype = $this->createCustomItem($normalizedId);
		$maxStack = max(1, $prototype->getMaxStackSize());
		while($remaining > 0){
			$stackAmount = min($remaining, $maxStack);
			$item = $this->createCustomItem($normalizedId, $stackAmount);
			$leftovers = $target->getInventory()->addItem($item);
			if($leftovers !== []){
				foreach($leftovers as $leftover){
					$target->getWorld()->dropItem($target->getPosition(), $leftover);
				}
			}

			$given += $stackAmount;
			$remaining -= $stackAmount;
		}

		return $given;
	}

	/**
	 * @param array<string, mixed> $definition
	 */
	public function createConfiguredCustomItem(string $id, array $definition, int $amount = 1) : Item{
		return $this->buildItemFromDefinition(strtolower(trim($id)), $definition, $amount);
	}

	public function getCustomItemId(Item $item) : string{
		return strtolower(trim($item->getNamedTag()->getString(self::ITEM_ID_TAG, "")));
	}

	public function onItemUse(PlayerItemUseEvent $event) : void{
		$player = $event->getPlayer();
		$definition = $this->getDefinitionForItem($event->getItem());
		if($definition === null || (string) ($definition["ability"]["trigger"] ?? "") !== "use"){
			return;
		}

		$event->cancel();
		$itemId = (string) $definition["id"];
		$cooldownRemaining = $this->getCooldownRemaining($player, $itemId);
		if($cooldownRemaining > 0){
			$player->sendMessage(TextFormat::colorize($this->message("cooldown", [
				"{item}" => (string) ($definition["name"] ?? $itemId),
				"{seconds}" => (string) $cooldownRemaining,
			], "&c{item} is on cooldown for {seconds}s.")));
			return;
		}

		$this->withAbilityLock($player, function() use ($player, $definition) : void{
			$this->applyAbility($player, $definition, null);
		});
		$this->startCooldown($player, $itemId, (float) ($definition["ability"]["cooldown_seconds"] ?? 0.0));
		$player->sendMessage(TextFormat::colorize($this->message("activated", [
			"{item}" => (string) ($definition["name"] ?? $itemId),
		], "&dActivated {item}&d.")));
	}

	public function onPlayerQuit(PlayerQuitEvent $event) : void{
		$this->clearCooldownState($event->getPlayer());
	}

	public function onEntityDamageByEntity(EntityDamageByEntityEvent $event) : void{
		$damager = $event->getDamager();
		if(!$damager instanceof Player){
			return;
		}

		if($this->isAbilityLocked($damager)){
			return;
		}

		$definition = $this->getDefinitionForItem($damager->getInventory()->getItemInHand());
		if($definition === null || (string) ($definition["ability"]["trigger"] ?? "") !== "hit"){
			return;
		}

		$itemId = (string) $definition["id"];
		$cooldownRemaining = $this->getCooldownRemaining($damager, $itemId);
		if($cooldownRemaining > 0){
			return;
		}

		if(!$this->shouldProc((array) ($definition["ability"] ?? []))){
			return;
		}

		$this->withAbilityLock($damager, function() use ($damager, $definition, $event) : void{
			$this->applyAbility($damager, $definition, $event);
		});
		$this->startCooldown($damager, $itemId, (float) ($definition["ability"]["cooldown_seconds"] ?? 0.0));
		$damager->sendMessage(TextFormat::colorize($this->message("activated", [
			"{item}" => (string) ($definition["name"] ?? $itemId),
		], "&dActivated {item}&d.")));
	}

	private function loadItemDefinitions() : void{
		$this->items = [];
		foreach((array) ($this->config["items"] ?? []) as $entry){
			if(!is_array($entry)){
				continue;
			}

			$id = strtolower(trim((string) ($entry["id"] ?? "")));
			if($id === ""){
				continue;
			}

			$material = strtolower(trim((string) ($entry["material"] ?? "")));
			if($material === ""){
				continue;
			}

			if(StringToItemParser::getInstance()->parse($material) === null){
				continue;
			}

			$entry["id"] = $id;
			$entry["material"] = $material;
			$ability = $entry["ability"] ?? null;
			if(is_array($ability) && $ability !== []){
				$trigger = strtolower(trim((string) ($ability["trigger"] ?? "")));
				$type = strtolower(trim((string) ($ability["type"] ?? "")));
				if(!in_array($trigger, self::ABILITY_TRIGGERS, true) || !in_array($type, self::ABILITY_TYPES, true)){
					continue;
				}

				$entry["ability"] = [
					"trigger" => $trigger,
					"type" => $type,
					"cooldown_seconds" => is_numeric($ability["cooldown_seconds"] ?? null) ? max(0.0, (float) $ability["cooldown_seconds"]) : 0.0,
					"proc_chance" => is_numeric($ability["proc_chance"] ?? null) ? min(1.0, max(0.0, (float) $ability["proc_chance"])) : 1.0,
					"settings" => (array) ($ability["settings"] ?? []),
				];
			}else{
				$entry["ability"] = [];
			}
			$this->items[$id] = $entry;
		}

		if($this->items === []){
			throw new RuntimeException("No valid custom items were configured");
		}
	}

	private function createCustomItem(string $id, int $amount = 1) : Item{
		$definition = $this->items[$id] ?? null;
		if($definition === null){
			throw new InvalidArgumentException("Unknown custom item id: {$id}");
		}

		return $this->buildItemFromDefinition($id, $definition, $amount);
	}

	/**
	 * @param array<string, mixed> $definition
	 */
	private function buildItemFromDefinition(string $id, array $definition, int $amount = 1) : Item{
		$item = StringToItemParser::getInstance()->parse((string) $definition["material"]);
		if($item === null){
			throw new RuntimeException("Invalid material configured for custom item {$id}");
		}

		$item->setCount(max(1, $amount));
		$item->setCustomName(TextFormat::RESET . TextFormat::colorize((string) ($definition["name"] ?? $id)));
		$lore = [];
		foreach((array) ($definition["lore"] ?? []) as $line){
			if(is_string($line)){
				$lore[] = TextFormat::RESET . TextFormat::colorize($line);
			}
		}
		$item->setLore($lore);
		if($item instanceof Armor && is_array($definition["custom_color"] ?? null)){
			$colorDefinition = (array) $definition["custom_color"];
			$item->setCustomColor(new Color(
				max(0, min(255, (int) ($colorDefinition["r"] ?? 0))),
				max(0, min(255, (int) ($colorDefinition["g"] ?? 0))),
				max(0, min(255, (int) ($colorDefinition["b"] ?? 0)))
			));
		}
		if($item instanceof Durable && (bool) ($definition["unbreakable"] ?? false)){
			$item->setUnbreakable();
		}

		$tag = $item->getNamedTag();
		$tag->setString(self::ITEM_ID_TAG, $id);
		foreach((array) ($definition["extra_tags"] ?? []) as $tagName => $tagValue){
			if(!is_string($tagName) || $tagName === ""){
				continue;
			}
			if(is_string($tagValue)){
				$tag->setString($tagName, $tagValue);
			}elseif(is_int($tagValue)){
				$tag->setInt($tagName, $tagValue);
			}elseif(is_float($tagValue)){
				$tag->setFloat($tagName, $tagValue);
			}elseif(is_bool($tagValue)){
				$tag->setByte($tagName, $tagValue ? 1 : 0);
			}
		}
		if((bool) ($definition["glint"] ?? false)){
			$tag->setTag("ench", new ListTag([], NBT::TAG_Compound));
		}else{
			$tag->removeTag("ench");
		}
		$item->setNamedTag($tag);
		return $item;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private function getDefinitionForItem(Item $item) : ?array{
		$itemId = $this->getCustomItemId($item);
		if($itemId === ""){
			return null;
		}

		return $this->items[$itemId] ?? null;
	}

	private function startCooldown(Player $player, string $itemId, float $seconds) : void{
		if($seconds <= 0.0){
			return;
		}

		$playerKey = strtolower($player->getName());
		$this->cooldowns[$playerKey] ??= [];
		$this->cooldowns[$playerKey][$itemId] = microtime(true) + $seconds;
	}

	private function getCooldownRemaining(Player $player, string $itemId) : int{
		$playerKey = strtolower($player->getName());
		$expiresAt = $this->cooldowns[$playerKey][$itemId] ?? null;
		if($expiresAt === null){
			return 0;
		}

		$remaining = $expiresAt - microtime(true);
		if($remaining <= 0){
			unset($this->cooldowns[$playerKey][$itemId]);
			if(isset($this->cooldowns[$playerKey]) && count($this->cooldowns[$playerKey]) === 0){
				unset($this->cooldowns[$playerKey]);
			}
			return 0;
		}

		return (int) ceil($remaining);
	}

	private function clearCooldownState(Player $player) : void{
		unset($this->cooldowns[strtolower($player->getName())]);
	}

	private function applyAbility(Player $player, array $definition, ?EntityDamageByEntityEvent $event) : void{
		$ability = (array) ($definition["ability"] ?? []);
		$type = (string) ($ability["type"] ?? "");
		$settings = (array) ($ability["settings"] ?? []);
		match($type){
			"lifesteal_strike" => $this->applyLifestealStrike($player, $event, $settings),
			"frostbite_strike" => $this->applyFrostbiteStrike($event, $settings),
			"execute_strike" => $this->applyExecuteStrike($event, $settings),
			"shadow_dash" => $this->applyShadowDash($player, $settings),
			"gravity_well" => $this->applyGravityWell($player, $settings),
			"battlecry" => $this->applyBattlecry($player, $settings),
			"chain_strike" => $this->applyChainStrike($player, $event, $settings),
			"fortify_burst" => $this->applyFortifyBurst($player, $settings),
			default => throw new RuntimeException("Unknown custom item ability type: {$type}"),
		};
	}

	private function withAbilityLock(Player $player, callable $callback) : void{
		$key = strtolower($player->getName());
		$this->abilityLocks[$key] = true;
		try{
			$callback();
		}finally{
			unset($this->abilityLocks[$key]);
		}
	}

	private function isAbilityLocked(Player $player) : bool{
		return isset($this->abilityLocks[strtolower($player->getName())]);
	}

	/**
	 * @param array<string, mixed> $ability
	 */
	private function shouldProc(array $ability) : bool{
		$chance = (float) ($ability["proc_chance"] ?? 1.0);
		$chance = min(1.0, max(0.0, $chance));
		if($chance >= 1.0){
			return true;
		}

		return mt_rand(1, 10000) <= (int) ($chance * 10000);
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	private function applyLifestealStrike(Player $player, ?EntityDamageByEntityEvent $event, array $settings) : void{
		if($event === null){
			return;
		}

		$bonusDamage = max(0.0, (float) ($settings["bonus_damage"] ?? 0.0));
		if($bonusDamage > 0){
			$event->setBaseDamage($event->getBaseDamage() + $bonusDamage);
		}

		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return;
		}

		$healPercent = max(0.0, (float) ($settings["heal_percent"] ?? 0.0));
		$maxHeal = max(0.0, (float) ($settings["max_heal"] ?? 0.0));
		$healAmount = $event->getBaseDamage() * $healPercent;
		if($maxHeal > 0){
			$healAmount = min($healAmount, $maxHeal);
		}
		if($healAmount <= 0){
			return;
		}

		$player->setHealth(min($player->getMaxHealth(), $player->getHealth() + $healAmount));
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	private function applyFrostbiteStrike(?EntityDamageByEntityEvent $event, array $settings) : void{
		if($event === null){
			return;
		}

		$bonusDamage = max(0.0, (float) ($settings["bonus_damage"] ?? 0.0));
		if($bonusDamage > 0){
			$event->setBaseDamage($event->getBaseDamage() + $bonusDamage);
		}

		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return;
		}

		$durationTicks = max(20, (int) ((float) ($settings["duration_seconds"] ?? 4.0) * 20));
		$slownessAmplifier = max(0, (int) ($settings["slowness_level"] ?? 1));
		$weaknessAmplifier = max(0, (int) ($settings["weakness_level"] ?? 0));
		$victim->getEffects()->add(new EffectInstance(VanillaEffects::SLOWNESS(), $durationTicks, $slownessAmplifier));
		$victim->getEffects()->add(new EffectInstance(VanillaEffects::WEAKNESS(), $durationTicks, $weaknessAmplifier));
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	private function applyExecuteStrike(?EntityDamageByEntityEvent $event, array $settings) : void{
		if($event === null){
			return;
		}

		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return;
		}

		$missingHealth = max(0.0, $victim->getMaxHealth() - $victim->getHealth());
		$multiplier = max(0.0, (float) ($settings["damage_per_missing_heart"] ?? 0.12));
		$bonusDamage = ($missingHealth / 2.0) * $multiplier;
		$maxBonus = max(0.0, (float) ($settings["max_bonus_damage"] ?? 6.0));
		if($maxBonus > 0){
			$bonusDamage = min($bonusDamage, $maxBonus);
		}

		if($bonusDamage > 0){
			$event->setBaseDamage($event->getBaseDamage() + $bonusDamage);
		}
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	private function applyShadowDash(Player $player, array $settings) : void{
		$horizontal = max(0.1, (float) ($settings["horizontal"] ?? 1.6));
		$vertical = (float) ($settings["vertical"] ?? 0.5);
		$direction = $player->getDirectionVector()->multiply($horizontal);
		$player->setMotion($direction->add(0.0, $vertical, 0.0));
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	private function applyGravityWell(Player $player, array $settings) : void{
		$radius = max(1.0, (float) ($settings["radius"] ?? 5.0));
		$pullStrength = max(0.1, (float) ($settings["pull_strength"] ?? 0.7));
		$vertical = (float) ($settings["vertical"] ?? 0.2);
		$selfSpeedLevel = max(0, (int) ($settings["self_speed_level"] ?? 1));
		$selfSpeedDurationTicks = max(20, (int) ((float) ($settings["self_speed_duration"] ?? 4.0) * 20));

		$center = $player->getLocation();
		$box = $player->getBoundingBox()->expandedCopy($radius, $radius, $radius);
		foreach($player->getWorld()->getNearbyEntities($box, $player) as $entity){
			if(!$entity instanceof Living){
				continue;
			}

			$dx = $center->x - $entity->getLocation()->x;
			$dz = $center->z - $entity->getLocation()->z;
			$distanceSquared = ($dx * $dx) + ($dz * $dz);
			if($distanceSquared > ($radius * $radius)){
				continue;
			}
			if($distanceSquared <= 0.0001){
				continue;
			}

			$scale = $pullStrength / sqrt($distanceSquared);
			$entity->setMotion(new Vector3($dx * $scale, $vertical, $dz * $scale));
		}

		$player->getEffects()->add(new EffectInstance(VanillaEffects::SPEED(), $selfSpeedDurationTicks, $selfSpeedLevel));
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	private function applyBattlecry(Player $player, array $settings) : void{
		$durationTicks = max(20, (int) ((float) ($settings["duration_seconds"] ?? 6.0) * 20));
		$resistanceLevel = max(0, (int) ($settings["resistance_level"] ?? 0));
		$strengthLevel = max(0, (int) ($settings["strength_level"] ?? 0));
		$healAmount = max(0.0, (float) ($settings["heal"] ?? 0.0));
		$cleanses = (bool) ($settings["cleanse"] ?? false);
		$radius = max(0.0, (float) ($settings["radius"] ?? 0.0));

		$targets = [$player];
		if($radius > 0.0){
			$box = $player->getBoundingBox()->expandedCopy($radius, $radius, $radius);
			foreach($player->getWorld()->getNearbyEntities($box, $player) as $entity){
				if($entity instanceof Player){
					$targets[] = $entity;
				}
			}
		}

		foreach($targets as $target){
			if($cleanses){
				$this->removeNegativeEffects($target);
			}
			$target->getEffects()->add(new EffectInstance(VanillaEffects::RESISTANCE(), $durationTicks, $resistanceLevel));
			$target->getEffects()->add(new EffectInstance(VanillaEffects::STRENGTH(), $durationTicks, $strengthLevel));
			if($healAmount > 0){
				$target->setHealth(min($target->getMaxHealth(), $target->getHealth() + $healAmount));
			}
		}
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	private function applyFortifyBurst(Player $player, array $settings) : void{
		$settings["cleanse"] = true;
		$settings["radius"] = max(0.0, (float) ($settings["radius"] ?? 5.5));
		$settings["duration_seconds"] = max(1.0, (float) ($settings["duration_seconds"] ?? 7.0));
		$settings["resistance_level"] = max(0, (int) ($settings["resistance_level"] ?? 1));
		$settings["strength_level"] = max(0, (int) ($settings["strength_level"] ?? 0));
		$settings["heal"] = max(0.0, (float) ($settings["heal"] ?? 3.0));
		$this->applyBattlecry($player, $settings);
		$durationTicks = max(20, (int) ((float) $settings["duration_seconds"] * 20));
		$player->getEffects()->add(new EffectInstance(VanillaEffects::ABSORPTION(), $durationTicks, max(0, (int) ($settings["absorption_level"] ?? 0))));
		$player->getEffects()->add(new EffectInstance(VanillaEffects::FIRE_RESISTANCE(), $durationTicks, 0));
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	private function applyChainStrike(Player $player, ?EntityDamageByEntityEvent $event, array $settings) : void{
		if($event === null){
			return;
		}

		$bonusDamage = max(0.0, (float) ($settings["bonus_damage"] ?? 0.0));
		if($bonusDamage > 0.0){
			$event->setBaseDamage($event->getBaseDamage() + $bonusDamage);
		}

		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return;
		}

		$chainRadius = max(1.0, (float) ($settings["chain_radius"] ?? 4.5));
		$chainDamageScale = max(0.0, (float) ($settings["chain_damage_scale"] ?? 0.35));
		$maxTargets = max(0, (int) ($settings["max_targets"] ?? 2));
		$secondarySlowness = max(0, (int) ($settings["slowness_level"] ?? 1));
		$secondaryDurationTicks = max(20, (int) ((float) ($settings["slowness_duration_seconds"] ?? 2.5) * 20));
		$box = $victim->getBoundingBox()->expandedCopy($chainRadius, $chainRadius, $chainRadius);
		$hits = 0;
		foreach($victim->getWorld()->getNearbyEntities($box, $victim) as $entity){
			if(!$entity instanceof Living || $entity === $player || $entity === $victim){
				continue;
			}

			$targetDamage = $event->getBaseDamage() * $chainDamageScale;
			if($targetDamage <= 0.0){
				continue;
			}

			$entity->attack(new EntityDamageByEntityEvent($player, $entity, EntityDamageEvent::CAUSE_ENTITY_ATTACK, $targetDamage));
			if($secondarySlowness > 0){
				$entity->getEffects()->add(new EffectInstance(VanillaEffects::SLOWNESS(), $secondaryDurationTicks, $secondarySlowness));
			}

			++$hits;
			if($maxTargets > 0 && $hits >= $maxTargets){
				break;
			}
		}
	}

	private function removeNegativeEffects(Player $player) : void{
		$effects = $player->getEffects();
		foreach([
			VanillaEffects::BLINDNESS(),
			VanillaEffects::DARKNESS(),
			VanillaEffects::FATAL_POISON(),
			VanillaEffects::HUNGER(),
			VanillaEffects::LEVITATION(),
			VanillaEffects::MINING_FATIGUE(),
			VanillaEffects::NAUSEA(),
			VanillaEffects::POISON(),
			VanillaEffects::SLOWNESS(),
			VanillaEffects::WEAKNESS(),
			VanillaEffects::WITHER(),
		] as $effect){
			$effects->remove($effect);
		}

		if($player->isOnFire()){
			$player->extinguish();
		}
	}

	private function message(string $key, array $replace = [], ?string $fallback = null) : string{
		$template = (string) ($this->config["messages"][$key] ?? ($fallback ?? ""));
		return str_replace(array_keys($replace), array_values($replace), $template);
	}
}
