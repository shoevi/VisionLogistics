<?php

declare(strict_types=1);

namespace vision\module\customarmor;

use InvalidArgumentException;
use pocketmine\command\Command;
use pocketmine\entity\effect\Effect;
use pocketmine\entity\effect\EffectInstance;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\event\Listener;
use pocketmine\event\entity\EntityDamageByChildEntityEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\entity\projectile\Projectile;
use pocketmine\item\Item;
use pocketmine\item\Axe;
use pocketmine\item\Bow;
use pocketmine\item\Durable;
use pocketmine\item\StringToItemParser;
use pocketmine\item\Sword;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\scheduler\TaskHandler;
use pocketmine\utils\TextFormat;
use RuntimeException;
use vision\command\CustomArmorCommand;
use vision\module\AbstractModule;
use vision\module\customitem\CustomItemModule;
use vision\module\enchant\EnchantModule;
use vision\module\ModuleContext;
use vision\module\regions\RegionsModule;
use function array_keys;
use function is_array;
use function is_numeric;
use function is_string;
use function strtolower;
use function trim;

final class CustomArmorModule extends AbstractModule implements Listener{
	private const ARMOR_SET_TAG = "vision_custom_armor_set";
	private const ARMOR_PIECE_TAG = "vision_custom_armor_piece";
	private const REQUIRED_PIECES = ["helmet", "chestplate", "leggings", "boots"];

	private ?Command $command = null;
	private ?TaskHandler $bonusTask = null;

	/**
	 * @var array<string, mixed>
	 */
	private array $config = [];

	/**
	 * @var array<string, array<string, mixed>>
	 */
	private array $sets = [];

	/**
	 * @var array<string, array<string, float>>
	 */
	private array $combatBuffs = [];

	/**
	 * @var array<string, array<string, float>>
	 */
	private array $lastAutoBless = [];

	/**
	 * @var array<string, mixed>
	 */
	private array $advancedCombat = [];

	/**
	 * @var array<string, array{stacks: int, expires_at: float}>
	 */
	private array $momentumStacks = [];

	protected function boot(ModuleContext $context) : void{
		$this->config = $context->getJsonResource("vision/modules/customarmor.json");
		$this->advancedCombat = $this->normalizeAdvancedCombatConfig((array) ($this->config["advanced_combat"] ?? []));
		$this->loadArmorSets();

		$this->command = new CustomArmorCommand($this, $this->config);
		$this->command->setPermission("vision.customarmor.use");
		$context->getServer()->getCommandMap()->register("vision", $this->command);

		$interval = (int) ($this->config["bonus_refresh_ticks"] ?? 40);
		$this->bonusTask = $context->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() use ($context) : void{
			$this->applyActiveSetBonuses();
		}), $interval > 0 ? $interval : 40);

		$context->getLogger()->info((string) ($this->config["messages"]["ready"] ?? "Custom armor module ready"));
	}

	public function onDisable() : void{
		if($this->command !== null){
			$this->command->unregister($this->getContext()->getServer()->getCommandMap());
			$this->command = null;
		}

		if($this->bonusTask !== null){
			$this->bonusTask->cancel();
			$this->bonusTask = null;
		}

		$this->combatBuffs = [];
		$this->lastAutoBless = [];
		$this->momentumStacks = [];
	}

	/**
	 * @return list<string>
	 */
	public function getSetIds() : array{
		return array_keys($this->sets);
	}

	public function giveSet(Player $target, string $setId, bool $applyCompatibleEnchants = false) : int{
		$normalizedId = strtolower(trim($setId));
		$set = $this->sets[$normalizedId] ?? null;
		if($set === null){
			throw new InvalidArgumentException((string) ($this->config["messages"]["unknown_set"] ?? "Unknown custom armor set"));
		}

		$given = 0;
		foreach(array_keys((array) ($set["pieces"] ?? [])) as $pieceId){
			$item = $this->createSetPiece($normalizedId, (string) $pieceId, $applyCompatibleEnchants);
			$leftovers = $target->getInventory()->addItem($item);
			if($leftovers !== []){
				foreach($leftovers as $leftover){
					$target->getWorld()->dropItem($target->getPosition(), $leftover);
				}
			}
			++$given;
		}

		return $given;
	}

	public function giveGodSet(Player $target, string $setId) : int{
		$items = $this->giveSet($target, $setId, true);
		$items += $this->giveGodWeapon($target, $setId);
		return $items;
	}

	public function giveHeroicSet(Player $target) : int{
		return $this->giveGodSet($target, "heroic");
	}

	public function giveGodWeapon(Player $target, string $setId) : int{
		$item = $this->createGodWeapon($setId);
		$leftovers = $target->getInventory()->addItem($item);
		if($leftovers !== []){
			foreach($leftovers as $leftover){
				$target->getWorld()->dropItem($target->getPosition(), $leftover);
			}
		}

		return 1;
	}

	public function createSetPiece(string $setId, string $pieceId, bool $applyCompatibleEnchants = false) : Item{
		$normalizedId = strtolower(trim($setId));
		$normalizedPieceId = strtolower(trim($pieceId));
		$set = $this->sets[$normalizedId] ?? null;
		if($set === null){
			throw new InvalidArgumentException((string) ($this->config["messages"]["unknown_set"] ?? "Unknown custom armor set"));
		}
		$piece = $set["pieces"][$normalizedPieceId] ?? null;
		if(!is_array($piece)){
			throw new InvalidArgumentException((string) ($this->config["messages"]["unknown_piece"] ?? "Unknown custom armor piece"));
		}

		$customItemModule = $this->getCustomItemModule();
		$definition = $piece;
		$pieceLore = [];
		foreach((array) ($piece["lore"] ?? []) as $line){
			if(is_string($line)){
				$pieceLore[] = $line;
			}
		}
		$setLore = [];
		foreach((array) ($set["bonus_lore"] ?? []) as $line){
			if(is_string($line)){
				$setLore[] = $line;
			}
		}
		if($setLore !== []){
			$definition["lore"] = $pieceLore === [] ? $setLore : array_merge($pieceLore, $setLore);
		}
		$definition["extra_tags"] = [
			self::ARMOR_SET_TAG => $normalizedId,
			self::ARMOR_PIECE_TAG => $normalizedPieceId,
		];
		$itemId = "armor_{$normalizedId}_{$normalizedPieceId}";
		$item = $customItemModule->createConfiguredCustomItem($itemId, $definition, 1);
		if($applyCompatibleEnchants){
			$item = $this->getEnchantModule()->getService()->applyCompatibleEnchantments($item);
		}
		return $item;
	}

	public function upgradeHeroicArmor(Item $item) : Item{
		$pieceId = null;
		foreach(self::REQUIRED_PIECES as $piece){
			$parserItem = StringToItemParser::getInstance()->parse("diamond_" . $piece);
			if($parserItem !== null && $parserItem->equals($item, false, false)){
				$pieceId = $piece;
				break;
			}
		}

		if($pieceId === null){
			throw new InvalidArgumentException((string) ($this->config["messages"]["heroic_upgrade_invalid"] ?? "Heroic Upgrade only works on diamond armor pieces"));
		}

		$upgraded = $this->createSetPiece("heroic", $pieceId, false);
		$service = $this->getEnchantModule()->getService();
		foreach($service->getAppliedEnchants($item) as $applied){
			$upgraded = $service->applyEnchantToItem($upgraded, $applied->id, $applied->level);
		}

		return $upgraded;
	}

	private function createGodWeapon(string $setId) : Item{
		$item = StringToItemParser::getInstance()->parse("netherite_sword");
		if($item === null){
			throw new RuntimeException("Netherite sword item is not available");
		}

		$setId = strtolower(trim($setId));
		$item->setCustomName(TextFormat::RESET . TextFormat::colorize("&0&l" . ($setId === "heroic" ? "Heroic" : ucfirst($setId)) . " Sword"));
		$item->setLore([
			TextFormat::RESET . TextFormat::colorize("&8&m------------------------"),
			TextFormat::RESET . TextFormat::colorize("&0&lGOD WEAPON"),
			TextFormat::RESET . TextFormat::colorize("&7Set: &f" . $setId),
			TextFormat::RESET . TextFormat::colorize("&7Type: &fNetherite Sword"),
			TextFormat::RESET . TextFormat::colorize("&8&m------------------------"),
		]);
		if($item instanceof Durable){
			$item->setUnbreakable();
		}

		$enchantService = $this->getEnchantModule()->getService();
		$item = $enchantService->applyCompatibleEnchantments($item);
		return $item;
	}

	private function applyActiveSetBonuses() : void{
		foreach($this->getContext()->getServer()->getOnlinePlayers() as $player){
			if(!$this->shouldApplyCombatTick($player)){
				$this->clearCombatState($player);
				continue;
			}

			$state = $this->getArmorState($player);
			$this->applyArmorState($player, $state);
		}
	}

	public function onEntityDamageByEntity(EntityDamageByEntityEvent $event) : void{
		$damager = $event->getDamager();
		if($damager instanceof Player){
			$state = $this->getArmorState($damager);
			$modifiers = $this->getCombatModifiers($damager, $state);
			$momentum = $this->getMomentumModifiers($damager, $state);
			$item = $damager->getInventory()->getItemInHand();
			$weaponBonus = $this->getWeaponBonus($item, $state);

			$finalDamageMultiplier = 1.0 + $modifiers["outgoing_damage"] + $momentum["outgoing_damage"] + $weaponBonus["outgoing_damage"];
			if($event instanceof EntityDamageByChildEntityEvent && $event->getChild() instanceof Projectile){
				$finalDamageMultiplier += $weaponBonus["projectile_damage"];
			}

			if($finalDamageMultiplier !== 1.0){
				$event->setBaseDamage(max(0.0, $event->getBaseDamage() * max(0.0, $finalDamageMultiplier)));
			}

			if($weaponBonus["knockback"] !== 0.0){
				$event->setKnockBack(max(0.0, $event->getKnockBack() + $weaponBonus["knockback"]));
			}

			$this->registerMomentumHit($damager, $state);
		}

		$victim = $event->getEntity();
		if($victim instanceof Player){
			$state = $this->getArmorState($victim);
			$modifiers = $this->getCombatModifiers($victim, $state);
			$knockbackReduction = min(0.9, max(0.0, $modifiers["knockback_reduction"]));
			if($knockbackReduction > 0.0){
				$event->setKnockBack(max(0.0, $event->getKnockBack() * (1.0 - $knockbackReduction)));
			}
		}
	}

	public function onEntityDamage(EntityDamageEvent $event) : void{
		$entity = $event->getEntity();
		if(!$entity instanceof Player){
			return;
		}

		$state = $this->getArmorState($entity);
		$activeSetId = $this->getActiveSetId($state);
		if($activeSetId === "ranger" && $event->getCause() === EntityDamageEvent::CAUSE_PROJECTILE){
			$event->setBaseDamage($event->getBaseDamage() * 0.75);
		}elseif($activeSetId === "supreme" && $event->getCause() === EntityDamageEvent::CAUSE_PROJECTILE){
			$event->setBaseDamage($event->getBaseDamage() * 1.10);
		}

		$modifiers = $this->getCombatModifiers($entity, $state);
		$momentum = $this->getMomentumModifiers($entity, $state);
		$totalIncomingModifier = $modifiers["incoming_damage"] + $momentum["incoming_damage"];
		if($totalIncomingModifier !== 0.0){
			$event->setModifier(-($event->getBaseDamage() * $totalIncomingModifier), EntityDamageEvent::MODIFIER_RESISTANCE);
		}
	}

	/**
	 * @param array{pieces: array<string, array{set_id: string, piece_id: string}>, set_counts: array<string, int>} $state
	 * @return array{outgoing_damage: float, incoming_damage: float, knockback_reduction: float}
	 */
	private function getCombatModifiers(Player $player, array $state) : array{
		$key = strtolower($player->getName());
		$modifiers = $this->combatBuffs[$key] ?? [
			"outgoing_damage" => 0.0,
			"incoming_damage" => 0.0,
			"knockback_reduction" => 0.0,
		];

		return [
			"outgoing_damage" => (float) $modifiers["outgoing_damage"],
			"incoming_damage" => (float) $modifiers["incoming_damage"],
			"knockback_reduction" => (float) $modifiers["knockback_reduction"],
		];
	}

	/**
	 * @param array{pieces: array<string, array{set_id: string, piece_id: string}>, set_counts: array<string, int>} $state
	 * @return array{outgoing_damage: float, projectile_damage: float, knockback: float}
	 */
	private function getWeaponBonus(\pocketmine\item\Item $item, array $state) : array{
		$bonus = [
			"outgoing_damage" => 0.0,
			"projectile_damage" => 0.0,
			"knockback" => 0.0,
		];

		$primarySet = $this->getPrimarySetState($state);
		if($primarySet === null || $primarySet["piece_count"] < 2){
			return $bonus;
		}

		$setId = $primarySet["set_id"];
		$pieceScale = min(1.0, max(0.0, $primarySet["piece_count"] / 4.0));
		if($item instanceof Sword){
			$bonus = match($setId){
				"dragon_slayer" => ["outgoing_damage" => 0.15, "projectile_damage" => 0.0, "knockback" => 0.10],
				"phantom" => ["outgoing_damage" => 0.05, "projectile_damage" => 0.0, "knockback" => 0.0],
				"supreme" => ["outgoing_damage" => 0.20, "projectile_damage" => 0.0, "knockback" => 0.05],
				"yijki" => ["outgoing_damage" => 0.20, "projectile_damage" => 0.0, "knockback" => 0.0],
				default => $bonus,
			};
		}elseif($item instanceof Axe){
			$bonus = match($setId){
				"ancient" => ["outgoing_damage" => 0.10, "projectile_damage" => 0.0, "knockback" => 0.05],
				"yeti" => ["outgoing_damage" => 0.075, "projectile_damage" => 0.0, "knockback" => 0.0],
				"koth" => ["outgoing_damage" => 0.075, "projectile_damage" => 0.0, "knockback" => 0.10],
				"dimensional_traveler" => ["outgoing_damage" => 0.10, "projectile_damage" => 0.0, "knockback" => 0.0],
				default => $bonus,
			};
		}elseif($item instanceof Bow){
			$bonus = match($setId){
				"ranger" => ["outgoing_damage" => 0.50, "projectile_damage" => 0.33, "knockback" => 0.0],
				"supreme" => ["outgoing_damage" => 0.10, "projectile_damage" => 0.0, "knockback" => 0.0],
				default => $bonus,
			};
		}

		$bonus["outgoing_damage"] *= $pieceScale;
		$bonus["projectile_damage"] *= $pieceScale;
		$bonus["knockback"] *= $pieceScale;
		return $bonus;
	}

	/**
	 * @param array{pieces: array<string, array{set_id: string, piece_id: string}>, set_counts: array<string, int>} $state
	 * @return array{set_id: string, piece_count: int}|null
	 */
	private function getPrimarySetState(array $state) : ?array{
		$selectedSetId = null;
		$selectedCount = 0;
		foreach($state["set_counts"] as $setId => $pieceCount){
			if($pieceCount > $selectedCount){
				$selectedSetId = $setId;
				$selectedCount = $pieceCount;
			}
		}

		if($selectedSetId === null || $selectedCount <= 0){
			return null;
		}

		return [
			"set_id" => $selectedSetId,
			"piece_count" => $selectedCount,
		];
	}

	private function getActiveSetId(array $state) : ?string{
		foreach($state["set_counts"] as $setId => $pieceCount){
			if($pieceCount >= 4){
				return $setId;
			}
		}

		return null;
	}

	private function applyArmorState(Player $player, array $state) : void{
		$key = strtolower($player->getName());
		$this->combatBuffs[$key] = [
			"outgoing_damage" => 0.0,
			"incoming_damage" => 0.0,
			"knockback_reduction" => 0.0,
		];

		foreach($state["pieces"] as $pieceId => $pieceState){
			$setId = $pieceState["set_id"];
			if($setId === "" || $pieceState["piece_id"] !== $pieceId){
				continue;
			}

			$set = $this->sets[$setId] ?? null;
			if($set === null){
				continue;
			}

			$this->applyBonusList($player, (array) ($set["pieces"][$pieceId]["piece_bonuses"] ?? []), 1);
		}

		foreach($state["set_counts"] as $setId => $pieceCount){
			$set = $this->sets[$setId] ?? null;
			if($set === null){
				continue;
			}

			foreach((array) ($set["set_bonuses"] ?? []) as $bonus){
				if((int) ($bonus["min_pieces"] ?? 4) > $pieceCount){
					continue;
				}

				$this->applyBonusList($player, [$bonus], $pieceCount);
				$this->combatBuffs[$key]["outgoing_damage"] += (float) ($bonus["outgoing_damage_percent"] ?? 0.0);
				$this->combatBuffs[$key]["incoming_damage"] += (float) ($bonus["incoming_damage_percent"] ?? 0.0);
				$this->combatBuffs[$key]["knockback_reduction"] += max(0.0, (float) ($bonus["knockback_reduction_percent"] ?? 0.0));
			}

			$this->handleAutoBless($player, $setId, $set, $pieceCount);
			$this->handleSetPassives($player, $setId, $set, $pieceCount);
		}

		if($this->combatBuffs[$key]["outgoing_damage"] === 0.0 && $this->combatBuffs[$key]["incoming_damage"] === 0.0 && $this->combatBuffs[$key]["knockback_reduction"] === 0.0){
			unset($this->combatBuffs[$key]);
		}
	}

	/**
	 * @param array<string, mixed> $set
	 */
	private function handleAutoBless(Player $player, string $setId, array $set, int $pieceCount) : void{
		$enabledPieces = (int) ($set["auto_bless_min_pieces"] ?? 4);
		if($pieceCount < $enabledPieces){
			return;
		}

		$intervalSeconds = max(1, (int) ($set["auto_bless_interval_seconds"] ?? 10));
		$key = strtolower($player->getName()) . ":{$setId}";
		$now = microtime(true);
		$nextAllowed = $this->lastAutoBless[$key]["next"] ?? 0.0;
		if($now < $nextAllowed){
			return;
		}

		$this->lastAutoBless[$key] = ["next" => $now + $intervalSeconds];
		if(($command = $this->getContext()->getServer()->getCommandMap()->getCommand("bless")) !== null){
			$command->execute($player, "bless", []);
		}
	}

	/**
	 * @param array<string, mixed> $set
	 */
	private function handleSetPassives(Player $player, string $setId, array $set, int $pieceCount) : void{
		switch($setId){
			case "ancient":
				if($pieceCount >= 4){
					$duration = max(20, (int) (($set["curse_duration_seconds"] ?? 6.0) * 20));
					$this->combatBuffs[strtolower($player->getName())]["outgoing_damage"] += max(0.0, (float) ($set["curse_damage_percent"] ?? 0.10));
					$player->getEffects()->add(new EffectInstance(VanillaEffects::STRENGTH(), $duration, max(0, (int) ($set["curse_strength_level"] ?? 0))));
				}
				break;
			case "dimensional_traveler":
				if($pieceCount >= 4){
					$player->getEffects()->add(new EffectInstance(VanillaEffects::SPEED(), 60, 1));
					$player->getEffects()->add(new EffectInstance(VanillaEffects::JUMP_BOOST(), 60, 0));
				}
				break;
			case "dragon_slayer":
				if($pieceCount >= 4){
					$player->getEffects()->add(new EffectInstance(VanillaEffects::RESISTANCE(), 60, 0));
				}
				break;
			case "engineer":
				if($pieceCount >= 4){
					$player->getEffects()->add(new EffectInstance(VanillaEffects::INVISIBILITY(), 60, 0));
				}
				break;
			case "koth":
				if($pieceCount >= 4){
					$player->getEffects()->add(new EffectInstance(VanillaEffects::RESISTANCE(), 40, 0));
				}
				break;
			case "mutant":
				if($pieceCount >= 4){
					$this->combatBuffs[strtolower($player->getName())]["outgoing_damage"] += 0.10;
					$this->combatBuffs[strtolower($player->getName())]["incoming_damage"] += 0.08;
				}
				break;
			case "phantom":
				if($pieceCount >= 4){
					$this->combatBuffs[strtolower($player->getName())]["outgoing_damage"] += 0.55;
					$this->combatBuffs[strtolower($player->getName())]["incoming_damage"] -= 0.25;
				}
				break;
			case "ranger":
				if($pieceCount >= 4){
					$player->getEffects()->add(new EffectInstance(VanillaEffects::SPEED(), 60, 1));
				}
				break;
			case "supreme":
				if($pieceCount >= 4){
					$player->getEffects()->add(new EffectInstance(VanillaEffects::HASTE(), 60, 0));
				}
				break;
			case "yeti":
				if($pieceCount >= 4){
					$player->getEffects()->add(new EffectInstance(VanillaEffects::RESISTANCE(), 60, 0));
				}
				break;
			case "yijki":
				if($pieceCount >= 4){
					$this->combatBuffs[strtolower($player->getName())]["incoming_damage"] += 0.35;
				}
				break;
		}
	}

	/**
	 * @return array{pieces: array<string, array{set_id: string, piece_id: string}>, set_counts: array<string, int>}
	 */
	private function getArmorState(Player $player) : array{
		$armorInventory = $player->getArmorInventory();
		$pieces = [
			"helmet" => $armorInventory->getHelmet(),
			"chestplate" => $armorInventory->getChestplate(),
			"leggings" => $armorInventory->getLeggings(),
			"boots" => $armorInventory->getBoots(),
		];

		$state = [
			"pieces" => [],
			"set_counts" => [],
		];

		foreach(self::REQUIRED_PIECES as $piece){
			$item = $pieces[$piece];
			$tag = $item->getNamedTag();
			$setId = strtolower(trim($tag->getString(self::ARMOR_SET_TAG, "")));
			$pieceId = strtolower(trim($tag->getString(self::ARMOR_PIECE_TAG, "")));
			$state["pieces"][$piece] = [
				"set_id" => $setId,
				"piece_id" => $pieceId,
			];

			if($setId !== "" && $pieceId === $piece){
				$state["set_counts"][$setId] = ($state["set_counts"][$setId] ?? 0) + 1;
			}
		}

		return $state;
	}

	/**
	 * @param array<string, mixed> $bonuses
	 */
	private function applyBonusList(Player $player, array $bonuses, int $pieceCount) : void{
		foreach($bonuses as $bonus){
			if(!is_array($bonus)){
				continue;
			}

			$minPieces = max(1, (int) ($bonus["min_pieces"] ?? 1));
			if($pieceCount < $minPieces){
				continue;
			}

			$effectName = strtolower(trim((string) ($bonus["effect"] ?? "")));
			$effect = $this->resolveEffect($effectName);
			if($effect !== null){
				$durationTicks = max(20, (int) ((float) ($bonus["duration_seconds"] ?? 3.0) * 20));
				$amplifier = max(0, (int) ($bonus["amplifier"] ?? 0));
				$player->getEffects()->add(new EffectInstance($effect, $durationTicks, $amplifier));
			}

			$healAmount = max(0.0, (float) ($bonus["heal"] ?? 0.0));
			if($healAmount > 0.0){
				$player->setHealth(min($player->getMaxHealth(), $player->getHealth() + $healAmount));
			}
		}
	}

	private function detectActiveSet(Player $player) : ?string{
		$armorInventory = $player->getArmorInventory();
		$worn = [
			"helmet" => $armorInventory->getHelmet(),
			"chestplate" => $armorInventory->getChestplate(),
			"leggings" => $armorInventory->getLeggings(),
			"boots" => $armorInventory->getBoots(),
		];

		$currentSetId = null;
		foreach(self::REQUIRED_PIECES as $piece){
			$item = $worn[$piece];
			$tag = $item->getNamedTag();
			$setId = strtolower(trim($tag->getString(self::ARMOR_SET_TAG, "")));
			$pieceId = strtolower(trim($tag->getString(self::ARMOR_PIECE_TAG, "")));
			if($setId === "" || $pieceId !== $piece){
				return null;
			}

			if($currentSetId === null){
				$currentSetId = $setId;
				continue;
			}

			if($setId !== $currentSetId){
				return null;
			}
		}

		return $currentSetId;
	}

	private function loadArmorSets() : void{
		$this->sets = [];
		foreach((array) ($this->config["sets"] ?? []) as $setEntry){
			if(!is_array($setEntry)){
				continue;
			}

			$id = strtolower(trim((string) ($setEntry["id"] ?? "")));
			if($id === ""){
				continue;
			}

			$pieces = (array) ($setEntry["pieces"] ?? []);
			foreach(self::REQUIRED_PIECES as $piece){
				if(!isset($pieces[$piece]) || !is_array($pieces[$piece])){
					continue 2;
				}
				$material = trim((string) ($pieces[$piece]["material"] ?? ""));
				if($material === ""){
					continue 2;
				}
			}

			$normalizedBonuses = [];
			foreach((array) ($setEntry["set_bonuses"] ?? []) as $bonus){
				$normalizedBonus = $this->normalizeBonus($bonus, 4);
				if($normalizedBonus !== null){
					$normalizedBonuses[] = $normalizedBonus;
				}
			}

			foreach($pieces as $pieceId => $pieceDefinition){
				if(!is_array($pieceDefinition)){
					continue;
				}

				$pieceBonuses = [];
				foreach((array) ($pieceDefinition["piece_bonuses"] ?? []) as $bonus){
					$normalizedBonus = $this->normalizeBonus($bonus, 1);
					if($normalizedBonus !== null){
						$pieceBonuses[] = $normalizedBonus;
					}
				}
				$pieces[$pieceId]["piece_bonuses"] = $pieceBonuses;
			}

			$this->sets[$id] = [
				"id" => $id,
				"name" => (string) ($setEntry["name"] ?? $id),
				"pieces" => $pieces,
				"set_bonuses" => $normalizedBonuses,
			];
		}

		if($this->sets === []){
			throw new RuntimeException("No valid custom armor sets were configured");
		}
	}

	/**
	 * @param array<string, mixed> $bonus
	 * @return array<string, mixed>|null
	 */
	private function normalizeBonus(array $bonus, int $defaultMinPieces) : ?array{
		if(!is_string($bonus["effect"] ?? null)){
			return null;
		}

		return [
			"effect" => strtolower(trim((string) $bonus["effect"])),
			"amplifier" => is_numeric($bonus["amplifier"] ?? null) ? (int) $bonus["amplifier"] : 0,
			"duration_seconds" => is_numeric($bonus["duration_seconds"] ?? null) ? max(0.1, (float) $bonus["duration_seconds"]) : 3.0,
			"min_pieces" => is_numeric($bonus["min_pieces"] ?? null) ? max(1, (int) $bonus["min_pieces"]) : $defaultMinPieces,
			"damage_reduction_percent" => is_numeric($bonus["damage_reduction_percent"] ?? null) ? max(0.0, (float) $bonus["damage_reduction_percent"]) : 0.0,
			"heal" => is_numeric($bonus["heal"] ?? null) ? max(0.0, (float) $bonus["heal"]) : 0.0,
		];
	}

	/**
	 * @param array<string, mixed> $config
	 * @return array<string, mixed>
	 */
	private function normalizeAdvancedCombatConfig(array $config) : array{
		return [
			"enabled" => (bool) ($config["enabled"] ?? true),
			"momentum_min_pieces" => max(2, (int) ($config["momentum_min_pieces"] ?? 3)),
			"momentum_max_stacks" => max(1, (int) ($config["momentum_max_stacks"] ?? 5)),
			"momentum_stack_gain_on_hit" => max(1, (int) ($config["momentum_stack_gain_on_hit"] ?? 1)),
			"momentum_decay_seconds" => max(1.0, (float) ($config["momentum_decay_seconds"] ?? 8.0)),
			"momentum_outgoing_damage_per_stack" => max(0.0, (float) ($config["momentum_outgoing_damage_per_stack"] ?? 0.015)),
			"momentum_incoming_reduction_per_stack" => max(0.0, (float) ($config["momentum_incoming_reduction_per_stack"] ?? 0.01)),
		];
	}

	/**
	 * @param array{pieces: array<string, array{set_id: string, piece_id: string}>, set_counts: array<string, int>} $state
	 */
	private function registerMomentumHit(Player $player, array $state) : void{
		if(!(bool) $this->advancedCombat["enabled"]){
			return;
		}

		$primarySet = $this->getPrimarySetState($state);
		$requiredPieces = (int) $this->advancedCombat["momentum_min_pieces"];
		$key = strtolower($player->getName());
		if($primarySet === null || $primarySet["piece_count"] < $requiredPieces){
			unset($this->momentumStacks[$key]);
			return;
		}

		$now = microtime(true);
		$existing = $this->momentumStacks[$key] ?? ["stacks" => 0, "expires_at" => 0.0];
		$currentStacks = (int) $existing["stacks"];
		if($now > (float) $existing["expires_at"]){
			$currentStacks = 0;
		}

		$currentStacks += (int) $this->advancedCombat["momentum_stack_gain_on_hit"];
		$currentStacks = min((int) $this->advancedCombat["momentum_max_stacks"], $currentStacks);

		$this->momentumStacks[$key] = [
			"stacks" => $currentStacks,
			"expires_at" => $now + (float) $this->advancedCombat["momentum_decay_seconds"],
		];
	}

	/**
	 * @param array{pieces: array<string, array{set_id: string, piece_id: string}>, set_counts: array<string, int>} $state
	 * @return array{outgoing_damage: float, incoming_damage: float}
	 */
	private function getMomentumModifiers(Player $player, array $state) : array{
		if(!(bool) $this->advancedCombat["enabled"]){
			return ["outgoing_damage" => 0.0, "incoming_damage" => 0.0];
		}

		$key = strtolower($player->getName());
		$entry = $this->momentumStacks[$key] ?? null;
		if($entry === null){
			return ["outgoing_damage" => 0.0, "incoming_damage" => 0.0];
		}

		$primarySet = $this->getPrimarySetState($state);
		$requiredPieces = (int) $this->advancedCombat["momentum_min_pieces"];
		if($primarySet === null || $primarySet["piece_count"] < $requiredPieces){
			unset($this->momentumStacks[$key]);
			return ["outgoing_damage" => 0.0, "incoming_damage" => 0.0];
		}

		$now = microtime(true);
		if($now > (float) $entry["expires_at"]){
			unset($this->momentumStacks[$key]);
			return ["outgoing_damage" => 0.0, "incoming_damage" => 0.0];
		}

		$stacks = max(0, (int) $entry["stacks"]);
		return [
			"outgoing_damage" => $stacks * (float) $this->advancedCombat["momentum_outgoing_damage_per_stack"],
			"incoming_damage" => $stacks * (float) $this->advancedCombat["momentum_incoming_reduction_per_stack"],
		];
	}

	private function getCustomItemModule() : CustomItemModule{
		$module = $this->getContext()->getManager()->get("customitem");
		if(!$module instanceof CustomItemModule){
			throw new RuntimeException("Custom item module is not available");
		}

		return $module;
	}

	private function getEnchantModule() : EnchantModule{
		$module = $this->getContext()->getManager()->get("enchant");
		if(!$module instanceof EnchantModule){
			throw new RuntimeException("Enchant module is not available");
		}

		return $module;
	}

	private function getRegionsModule() : RegionsModule{
		$module = $this->getContext()->getManager()->get("regions");
		if(!$module instanceof RegionsModule){
			throw new RuntimeException("Regions module is not available");
		}

		return $module;
	}

	private function shouldApplyCombatTick(Player $player) : bool{
		$regions = $this->getRegionsModule();
		if(!$regions->isPvpEnabledAt($player->getPosition())){
			return false;
		}

		$radius = max(1.0, (float) ($this->config["combat_tick_nearby_radius"] ?? 12.0));
		$radiusSquared = $radius * $radius;
		$origin = $player->getPosition();
		foreach($player->getWorld()->getPlayers() as $nearby){
			if($nearby->getId() === $player->getId()){
				continue;
			}

			if($origin->distanceSquared($nearby->getPosition()) > $radiusSquared){
				continue;
			}

			if($regions->isPvpEnabledAt($nearby->getPosition())){
				return true;
			}
		}

		return false;
	}

	private function clearCombatState(Player $player) : void{
		$key = strtolower($player->getName());
		unset($this->combatBuffs[$key], $this->momentumStacks[$key]);
	}

	private function resolveEffect(string $name) : ?Effect{
		return match($name){
			"absorption" => VanillaEffects::ABSORPTION(),
			"blindness" => VanillaEffects::BLINDNESS(),
			"darkness" => VanillaEffects::DARKNESS(),
			"fire_resistance" => VanillaEffects::FIRE_RESISTANCE(),
			"haste" => VanillaEffects::HASTE(),
			"hunger" => VanillaEffects::HUNGER(),
			"invisibility" => VanillaEffects::INVISIBILITY(),
			"speed" => VanillaEffects::SPEED(),
			"strength" => VanillaEffects::STRENGTH(),
			"resistance" => VanillaEffects::RESISTANCE(),
			"regeneration" => VanillaEffects::REGENERATION(),
			"jump_boost" => VanillaEffects::JUMP_BOOST(),
			"levitation" => VanillaEffects::LEVITATION(),
			"mining_fatigue" => VanillaEffects::MINING_FATIGUE(),
			"nausea" => VanillaEffects::NAUSEA(),
			"night_vision" => VanillaEffects::NIGHT_VISION(),
			"poison" => VanillaEffects::POISON(),
			"saturation" => VanillaEffects::SATURATION(),
			"slowness" => VanillaEffects::SLOWNESS(),
			"water_breathing" => VanillaEffects::WATER_BREATHING(),
			"weakness" => VanillaEffects::WEAKNESS(),
			"wither" => VanillaEffects::WITHER(),
			default => null,
		};
	}

	public function message(string $key, array $replace = [], ?string $fallback = null) : string{
		$template = (string) ($this->config["messages"][$key] ?? ($fallback ?? ""));
		return str_replace(array_keys($replace), array_values($replace), $template);
	}
}
