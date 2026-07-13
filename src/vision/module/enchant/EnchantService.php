<?php

declare(strict_types=1);

namespace vision\module\enchant;

use InvalidArgumentException;
use Closure;
use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\ProjectileHitEntityEvent;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\math\Vector3;
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\scheduler\TaskScheduler;
use pocketmine\utils\TextFormat;
use pocketmine\world\particle\FloatingTextParticle;
use pocketmine\world\sound\EndermanTeleportSound;
use pocketmine\world\sound\ExplodeSound;
use pocketmine\world\sound\TotemUseSound;
use pocketmine\world\sound\XpCollectSound;
use pocketmine\world\sound\XpLevelUpSound;
use RuntimeException;
use vision\module\enchant\types\AppliedEnchant;
use vision\module\enchant\types\EnchantTrigger;
use vision\module\enchant\types\EnchantType;
use vision\module\enchant\types\ParticleFx;
use vision\module\enchant\types\ProcContext;
use vision\module\customarmor\CustomArmorModule;
use function cos;
use function array_merge;
use function array_values;
use function count;
use function explode;
use function in_array;
use function max;
use function microtime;
use function min;
use function number_format;
use function pi;
use function random_int;
use function sin;
use function sqrt;
use function str_starts_with;
use function strtolower;
use function trim;
use function usort;

final class EnchantService{
	private const ITEM_ENCHANTS_TAG = "vision_enchants";
	private const BOOK_TAG = "vision_enchant_book";
	private const UTILITY_TAG = "vision_enchant_utility";
	private const WHITE_SCROLL_PROTECTION_TAG = "vision_white_scroll_protection";
	private const CHRONO_RELIC_ID = "chrono_relic";

	/**
	 * @var array<string, float>
	 */
	private array $cooldowns = [];

	/**
	 * @var array<string, array{window_start: float, procs: int}>
	 */
	private array $procWindows = [];

	/**
	 * @var array<string, float>
	 */
	private array $procTextCooldowns = [];

	/**
	 * @var array<string, list<array{x: float, y: float, z: float, expires_at: float}>>
	 */
	private array $procTextPositionLocks = [];

	/**
	 * @var array<string, bool>
	 */
	private array $procTextHiddenPlayers = [];

	private ?Closure $customArmorResolver = null;
	private bool $processingCombatTrigger = false;

	public function __construct(
		private EnchantRegistry $registry,
		private array $config = [],
		private ?TaskScheduler $scheduler = null,
		?Closure $customArmorResolver = null
	){
		$this->customArmorResolver = $customArmorResolver;
	}

	/**
	 * @return list<EnchantType>
	 */
	public function listDefinitions() : array{
		return $this->registry->all();
	}

	/**
	 * @return list<AppliedEnchant>
	 */
	public function getAppliedEnchants(Item $item) : array{
		$listTag = $item->getNamedTag()->getTag(self::ITEM_ENCHANTS_TAG);
		if(!$listTag instanceof ListTag){
			return [];
		}

		$applied = [];
		foreach($listTag as $entry){
			if(!$entry instanceof CompoundTag){
				continue;
			}
			$id = strtolower(trim($entry->getString("id", "")));
			$level = max(1, $entry->getInt("lvl", 1));
			if($id === ""){
				continue;
			}

			$applied[] = new AppliedEnchant($id, $level);
		}

		return $applied;
	}

	public function applyEnchantToItem(Item $item, string $enchantId, int $level) : Item{
		$enchantId = strtolower(trim($enchantId));
		$level = max(1, $level);
		$definition = $this->registry->get($enchantId);
		if($definition === null){
			throw new InvalidArgumentException("Unknown enchant '{$enchantId}'");
		}
		if(!$definition->supportsItem($item)){
			throw new RuntimeException("That enchant does not apply to this item");
		}

		$level = min($level, $definition->maxLevel());
		$current = $this->getAppliedEnchants($item);
		foreach($current as $entry){
			$existing = $this->registry->get($entry->id);
			if($entry->id !== $definition->id() && ($definition->conflictsWith($entry->id) || ($existing !== null && $existing->conflictsWith($definition->id())))){
				throw new RuntimeException("Enchant '{$definition->name()}' conflicts with '{$entry->id}'");
			}
		}

		$updated = [];
		$replaced = false;
		foreach($current as $entry){
			if($entry->id === $definition->id()){
				$entry->level = max($entry->level, $level);
				$replaced = true;
			}
			$updated[] = $entry;
		}
		if(!$replaced){
			$updated[] = new AppliedEnchant($definition->id(), $level);
		}

		$newItem = clone $item;
		$this->writeAppliedEnchants($newItem, $updated);
		$this->prependAppliedEnchantLore($newItem, $definition, $level);
		return $newItem;
	}

	/**
	 * Applies every compatible custom enchant at its maximum level, while respecting conflict rules.
	 */
	public function applyCompatibleEnchantments(Item $item) : Item{
		$definitions = $this->registry->all();
		usort($definitions, static function(EnchantType $a, EnchantType $b) : int{
			$rarityCmp = $b->rarity()->weight() <=> $a->rarity()->weight();
			if($rarityCmp !== 0){
				return $rarityCmp;
			}

			$priorityCmp = $b->priority() <=> $a->priority();
			if($priorityCmp !== 0){
				return $priorityCmp;
			}

			return $a->id() <=> $b->id();
		});

		$updated = clone $item;
		$selected = [];
		foreach($this->getAppliedEnchants($updated) as $entry){
			$selected[$entry->id] = true;
		}

		foreach($definitions as $definition){
			if(!$definition->supportsItem($updated)){
				continue;
			}
			if(isset($selected[$definition->id()])){
				continue;
			}

			$conflicts = false;
			foreach(array_keys($selected) as $selectedId){
				$selectedDefinition = $this->registry->get($selectedId);
				if($selectedDefinition === null){
					continue;
				}

				if($definition->conflictsWith($selectedId) || $selectedDefinition->conflictsWith($definition->id())){
					$conflicts = true;
					break;
				}
			}

			if($conflicts){
				continue;
			}

			$updated = $this->applyEnchantToItem($updated, $definition->id(), $definition->maxLevel());
			$selected[$definition->id()] = true;
		}

		return $updated;
	}

	public function createEnchantBook(string $enchantId, int $level) : Item{
		$enchant = $this->registry->get(strtolower(trim($enchantId)));
		if($enchant === null){
			throw new InvalidArgumentException("Unknown enchant '{$enchantId}'");
		}

		$level = max(1, min($level, $enchant->maxLevel()));
		$item = VanillaItems::ENCHANTED_BOOK();
		$item->setCustomName(TextFormat::RESET . TextFormat::colorize($enchant->name() . " &7[" . $level . "]"));
		$item->setLore([
			TextFormat::RESET . TextFormat::colorize("&bEnchant " . $level),
			TextFormat::RESET . TextFormat::colorize("&7" . $enchant->description()),
			TextFormat::RESET . TextFormat::colorize("&7Applies to: &f" . $this->formatEnchantTargetLore($enchant)),
		]);

		$tag = $item->getNamedTag();
		$tag->setTag(self::BOOK_TAG, CompoundTag::create()
			->setString("id", $enchant->id())
			->setInt("lvl", $level));
		$item->setNamedTag($tag);
		return $item;
	}

	/**
	 * @return list<string>
	 */
	public function listUtilityItemIds() : array{
		return [
			"black_scroll",
			"white_scroll",
			"holy_white_scroll",
			"enhancement_orb",
			"ascension_core",
			"null_scroll",
			"purity_crystal",
			"safeguard_totem",
			"chaos_orb",
			"bookmaster_seal",
			"vortex_orb",
			"shockwave_beacon",
			"phase_cube",
			"blood_sigil",
			"stasis_totem",
			"guardian_idol",
			"void_anchor",
			self::CHRONO_RELIC_ID,
			"heroic_upgrade",
		];
	}

	/**
	 * @return list<string>
	 */
	public function listActiveUtilityItemIds() : array{
		return ["vortex_orb", "shockwave_beacon", "phase_cube", "blood_sigil", "stasis_totem", "guardian_idol", "void_anchor", self::CHRONO_RELIC_ID];
	}

	public function isActiveUtilityId(string $utilityId) : bool{
		return in_array(strtolower(trim($utilityId)), $this->listActiveUtilityItemIds(), true);
	}

	public function createUtilityItem(string $utilityId) : Item{
		$utilityId = strtolower(trim($utilityId));
		$item = match($utilityId){
			"black_scroll" => VanillaItems::INK_SAC(),
			"white_scroll" => VanillaItems::PAPER(),
			"holy_white_scroll" => VanillaItems::PAPER(),
			"enhancement_orb" => VanillaItems::DYE(),
			"ascension_core" => VanillaItems::NETHER_STAR(),
			"null_scroll" => VanillaItems::PAPER(),
			"purity_crystal" => VanillaItems::DIAMOND(),
			"safeguard_totem" => VanillaItems::GOLD_INGOT(),
			"chaos_orb" => VanillaItems::ENDER_PEARL(),
			"bookmaster_seal" => VanillaItems::BOOK(),
			"vortex_orb" => VanillaItems::ENDER_PEARL(),
			"shockwave_beacon" => VanillaItems::NETHER_STAR(),
			"phase_cube" => VanillaItems::DIAMOND(),
			"blood_sigil" => VanillaItems::GOLD_INGOT(),
			"stasis_totem" => VanillaItems::BOOK(),
			"guardian_idol" => VanillaItems::NETHER_STAR(),
			"void_anchor" => VanillaItems::ENDER_PEARL(),
			self::CHRONO_RELIC_ID => VanillaItems::NETHER_STAR(),
			"heroic_upgrade" => VanillaItems::LEATHER(),
			default => throw new InvalidArgumentException("Unknown utility item '{$utilityId}'"),
		};

		[$name, $description] = match($utilityId){
			"black_scroll" => ["&8&lBlack Scroll", "Removes one random enchant from an item into a book."],
			"white_scroll" => ["&f&lWhite Scroll", "Adds 1 protection stack to help secure risky enchants."],
			"holy_white_scroll" => ["&b&lHoly White Scroll", "Adds 3 protection stacks to your item."],
			"enhancement_orb" => ["&a&lEnhancement Orb", "Boosts one random enchant by +1 (up to max)."],
			"ascension_core" => ["&6&lAscension Core", "Upgrades the lowest upgradable enchant on an item by +1."],
			"null_scroll" => ["&7&lNull Scroll", "Removes the lowest-level enchant and returns it as a book."],
			"purity_crystal" => ["&b&lPurity Crystal", "Wipes all enchants and white-scroll protection from the item."],
			"safeguard_totem" => ["&e&lSafeguard Totem", "Adds 5 white-scroll protection stacks at once."],
			"chaos_orb" => ["&5&lChaos Orb", "Rerolls one enchant into a new compatible enchant."],
			"bookmaster_seal" => ["&d&lBookmaster Seal", "Applied to an enchant book to raise its level by +1."],
			"vortex_orb" => ["&9&lVortex Orb", "Right-click to yank nearby enemies into your melee range."],
			"shockwave_beacon" => ["&6&lShockwave Beacon", "Right-click to blast nearby enemies away with force."],
			"phase_cube" => ["&d&lPhase Cube", "Right-click to perform a rapid forward combat blink."],
			"blood_sigil" => ["&c&lBlood Sigil", "Right-click for an instant clutch heal burst."],
			"stasis_totem" => ["&3&lStasis Totem", "Right-click to freeze enemy momentum around you."],
			"guardian_idol" => ["&b&lGuardian Idol", "Right-click to unleash a sentinel shock ring around your position."],
			"void_anchor" => ["&5&lVoid Anchor", "Right-click to drag nearby enemies inward and lock their movement."],
			self::CHRONO_RELIC_ID => ["&5&lChrono Relic", "Build charge in combat, then unleash tiered ultimate abilities."],
			"heroic_upgrade" => ["&0&lHeroic Upgrade", "Drag onto diamond armor to forge black heroic leather armor."],
			default => ["&7Utility", "Utility item"],
		};
		$item->setCustomName(TextFormat::RESET . TextFormat::colorize($name));
		$tag = $item->getNamedTag();
		$tag->setTag(self::UTILITY_TAG, CompoundTag::create()->setString("id", $utilityId));
		$item->setNamedTag($tag);
		if($utilityId === self::CHRONO_RELIC_ID){
			return $this->setChronoRelicCharge($item, 0);
		}
		$actionHint = $this->isActiveUtilityId($utilityId) ? "&7Right-click to activate in combat" : "&7Drag 'n Drop to apply to respected armor";
		$item->setLore([
			TextFormat::RESET . TextFormat::colorize("&7" . $description),
			TextFormat::RESET . TextFormat::colorize($actionHint),
		]);
		return $item;
	}

	/**
	 * @return array{id: string}|null
	 */
	public function extractUtilityItem(Item $item) : ?array{
		$tag = $item->getNamedTag()->getTag(self::UTILITY_TAG);
		if(!$tag instanceof CompoundTag){
			return null;
		}

		$id = strtolower(trim($tag->getString("id", "")));
		if($id === "" || !in_array($id, $this->listUtilityItemIds(), true)){
			return null;
		}

		return ["id" => $id];
	}

	public function isUtilityItem(Item $item) : bool{
		return $this->extractUtilityItem($item) !== null;
	}

	/**
	 * @return array{id: string, level: int}|null
	 */
	public function extractEnchantBook(Item $item) : ?array{
		$tag = $item->getNamedTag()->getTag(self::BOOK_TAG);
		if(!$tag instanceof CompoundTag){
			return null;
		}

		$id = strtolower(trim($tag->getString("id", "")));
		$level = max(1, $tag->getInt("lvl", 1));
		if($id === "" || $this->registry->get($id) === null){
			return null;
		}

		return [
			"id" => $id,
			"level" => $level,
		];
	}

	public function isEnchantBook(Item $item) : bool{
		return $this->extractEnchantBook($item) !== null;
	}

	public function applyBookToItem(Item $book, Item $target) : Item{
		$data = $this->extractEnchantBook($book);
		if($data === null){
			throw new InvalidArgumentException("That item is not a valid enchant book");
		}

		return $this->applyEnchantToItem($target, $data["id"], $data["level"]);
	}

	/**
	 * @return array{item: Item, reward: ?Item, message: string}
	 */
	public function applyUtilityToItem(Item $utility, Item $target) : array{
		$data = $this->extractUtilityItem($utility);
		if($data === null){
			throw new InvalidArgumentException("That item is not a valid enchant utility");
		}
		if($this->isActiveUtilityId($data["id"])){
			throw new RuntimeException("This custom item is activated by right-click, not drag-and-drop");
		}

		return match($data["id"]){
			"black_scroll" => $this->applyBlackScroll($target),
			"white_scroll" => $this->applyWhiteScroll($target, 1),
			"holy_white_scroll" => $this->applyWhiteScroll($target, 3),
			"enhancement_orb" => $this->applyEnhancementOrb($target),
			"ascension_core" => $this->applyAscensionCore($target),
			"null_scroll" => $this->applyNullScroll($target),
			"purity_crystal" => $this->applyPurityCrystal($target),
			"safeguard_totem" => $this->applyWhiteScroll($target, 5),
			"chaos_orb" => $this->applyChaosOrb($target),
			"bookmaster_seal" => $this->applyBookmasterSeal($target),
			"heroic_upgrade" => $this->applyHeroicUpgrade($target),
			default => throw new RuntimeException("Unsupported utility item"),
		};
	}

	/**
	 * @return array{message: string, consume: bool, updated_item: ?Item}
	 */
	public function activateUtilityItem(Player $player, Item $item, string $utilityId) : array{
		$utilityId = strtolower(trim($utilityId));
		if(!$this->isActiveUtilityId($utilityId)){
			throw new RuntimeException("This utility item does not have an active right-click effect");
		}

		return match($utilityId){
			"vortex_orb" => ["message" => $this->activateVortexOrb($player), "consume" => true, "updated_item" => null],
			"shockwave_beacon" => ["message" => $this->activateShockwaveBeacon($player), "consume" => true, "updated_item" => null],
			"phase_cube" => ["message" => $this->activatePhaseCube($player), "consume" => true, "updated_item" => null],
			"blood_sigil" => ["message" => $this->activateBloodSigil($player), "consume" => true, "updated_item" => null],
			"stasis_totem" => ["message" => $this->activateStasisTotem($player), "consume" => true, "updated_item" => null],
			"guardian_idol" => ["message" => $this->activateGuardianIdol($player), "consume" => true, "updated_item" => null],
			"void_anchor" => ["message" => $this->activateVoidAnchor($player), "consume" => true, "updated_item" => null],
			self::CHRONO_RELIC_ID => $this->activateChronoRelic($player, $item),
			default => throw new RuntimeException("Unsupported active utility item"),
		};
	}

	public function addChronoRelicCharge(Player $player, int $amount) : bool{
		$amount = max(0, $amount);
		if($amount === 0){
			return false;
		}

		$inventory = $player->getInventory();
		for($slot = 0; $slot < $inventory->getSize(); $slot++){
			$item = $inventory->getItem($slot);
			$data = $this->extractUtilityItem($item);
			if($data === null || (string) $data["id"] !== self::CHRONO_RELIC_ID){
				continue;
			}

			$current = $this->getChronoRelicCharge($item);
			$next = min(100, $current + $amount);
			if($next === $current){
				return false;
			}

			$inventory->setItem($slot, $this->setChronoRelicCharge($item, $next));
			return $current < 100 && $next >= 100;
		}

		return false;
	}

	/**
	 * @return list<string>
	 */
	public function describeAppliedEnchants(Item $item) : array{
		$lines = [];
		foreach($this->getAppliedEnchants($item) as $entry){
			$enchant = $this->registry->get($entry->id);
			if($enchant === null){
				continue;
			}
			$lines[] = $enchant->name() . " " . $entry->level . "/" . $enchant->maxLevel();
		}
		return $lines;
	}

	/**
	 * @param array<string, mixed> $context
	 * @param list<Item> $extraItems
	 */
	public function dispatchTrigger(Player $actor, EnchantTrigger $trigger, Item $sourceItem, array $context = [], array $extraItems = []) : void{
		$isCombatTrigger = in_array($trigger, [
			EnchantTrigger::ON_HIT,
			EnchantTrigger::ON_DAMAGED,
			EnchantTrigger::ON_KILL,
			EnchantTrigger::ON_PROJECTILE_HIT,
		], true);
		if($isCombatTrigger && $this->processingCombatTrigger){
			return;
		}

		if($isCombatTrigger){
			$this->processingCombatTrigger = true;
		}

		$context["trigger"] = $trigger;
		try{
			$procContext = new ProcContext($actor, $trigger, $sourceItem, $context, $extraItems);
			$entries = $this->collectTriggerEntries($procContext);
			foreach($entries as $entry){
				$enchant = $entry["enchant"];
				$level = $entry["level"];
				if($this->isOnCooldown($actor, $trigger, $enchant)){
					continue;
				}

				$runtime = [
					"proc_fatigue" => $this->getProcFatigue($actor, $trigger),
					"recent_procs" => $this->getRecentProcCount($actor, $trigger),
				];
				$roll = random_int(1, 10000) / 10000.0;
				if(!$enchant->shouldProc($procContext, $level, $roll, $runtime)){
					continue;
				}

				$enchant->proc($procContext, $level, $runtime);
				$this->showProcFloatingText($procContext, $enchant, $level);
				$this->registerProc($actor, $trigger);
				$this->startCooldown($actor, $trigger, $enchant);
			}
		}finally{
			if($isCombatTrigger){
				$this->processingCombatTrigger = false;
			}
		}
	}

	private function showProcFloatingText(ProcContext $context, EnchantType $enchant, int $level) : void{
		if(!(bool) ($this->config["show_proc_floating_text"] ?? true)){
			return;
		}

		$anchor = $this->resolveProcTextAnchor($context);
		$key = strtolower((string) $anchor->getId()) . ":" . $enchant->id();
		$now = microtime(true);
		$cooldown = max(0.08, (float) ($this->config["proc_floating_text_cooldown_seconds"] ?? 0.45));
		$next = $this->procTextCooldowns[$key] ?? 0.0;
		if($now < $next){
			return;
		}
		$this->procTextCooldowns[$key] = $now + $cooldown;

		$text = TextFormat::colorize($enchant->name() . " &7" . $level);
		$particle = new FloatingTextParticle("", $text);
		$position = $this->resolveProcTextPosition($anchor);
		$world = $anchor->getWorld();
		$receivers = $this->collectProcTextReceivers($anchor, $position);
		if($receivers === []){
			return;
		}
		$world->addParticle($position, $particle, $receivers);

		$lifetimeTicks = max(8, (int) ($this->config["proc_floating_text_lifetime_ticks"] ?? 18));
		if($this->scheduler !== null){
			$this->scheduler->scheduleDelayedTask(new ClosureTask(static function() use ($world, $position, $particle, $receivers) : void{
				$particle->setInvisible(true);
				$world->addParticle($position, $particle, $receivers);
			}), $lifetimeTicks);
		}
	}

	/**
	 * @return list<Player>
	 */
	private function collectProcTextReceivers(Living $anchor, Vector3 $position) : array{
		$receivers = [];
		$distanceSquared = max(16.0, (float) ($this->config["proc_floating_text_view_distance"] ?? 24.0));
		$distanceSquared *= $distanceSquared;
		foreach($anchor->getWorld()->getPlayers() as $viewer){
			if($this->isProcFloatingTextVisible($viewer) && $viewer->getPosition()->distanceSquared($position) <= $distanceSquared){
				$receivers[] = $viewer;
			}
		}

		return $receivers;
	}

	private function resolveProcTextPosition(Living $anchor) : Vector3{
		$world = $anchor->getWorld();
		$key = $world->getId() . ":" . $anchor->getId();
		$now = microtime(true);
		$ttl = max(0.10, (float) ($this->config["proc_floating_text_overlap_memory_seconds"] ?? 0.55));
		$locks = $this->procTextPositionLocks[$key] ?? [];
		$locks = array_values(array_filter($locks, static fn(array $entry) : bool => $entry["expires_at"] > $now));

		$baseX = $anchor->getLocation()->x;
		$baseY = $anchor->getLocation()->y + min(0.95, max(0.38, $anchor->getEyeHeight() * 0.58));
		$baseZ = $anchor->getLocation()->z;
		$attempts = max(4, (int) ($this->config["proc_floating_text_position_attempts"] ?? 9));
		$minDistance = max(0.30, (float) ($this->config["proc_floating_text_min_separation"] ?? 0.52));
		$minDistanceSquared = $minDistance * $minDistance;

		$best = null;
		$bestScore = -1.0;
		for($i = 0; $i < $attempts; $i++){
			$angle = (random_int(0, 6283) / 1000.0);
			$radius = random_int(36, 92) / 100.0;
			$verticalJitter = (random_int(-10, 16) / 100.0);
			$candidate = new Vector3(
				$baseX + (cos($angle) * $radius),
				$baseY + $verticalJitter,
				$baseZ + (sin($angle) * $radius)
			);

			$nearest = 999.0;
			foreach($locks as $entry){
				$dx = $candidate->x - $entry["x"];
				$dy = $candidate->y - $entry["y"];
				$dz = $candidate->z - $entry["z"];
				$distance = ($dx * $dx) + ($dy * $dy) + ($dz * $dz);
				if($distance < $nearest){
					$nearest = $distance;
				}
			}

			if($locks === []){
				$best = $candidate;
				break;
			}
			if($nearest >= $minDistanceSquared){
				$best = $candidate;
				break;
			}
			if($nearest > $bestScore){
				$best = $candidate;
				$bestScore = $nearest;
			}
		}

		$best ??= new Vector3($baseX + 0.45, $baseY, $baseZ);
		$locks[] = [
			"x" => $best->x,
			"y" => $best->y,
			"z" => $best->z,
			"expires_at" => $now + $ttl,
		];
		$this->procTextPositionLocks[$key] = $locks;

		return $best;
	}

	private function resolveProcTextAnchor(ProcContext $context) : Living{
		$event = $context->getEvent();
		if($event instanceof EntityDamageByEntityEvent && $event->getEntity() instanceof Living){
			return $event->getEntity();
		}
		if($event instanceof ProjectileHitEntityEvent && $event->getEntityHit() instanceof Living){
			return $event->getEntityHit();
		}

		return $context->actor;
	}

	public function isGlobalProcFloatingTextEnabled() : bool{
		return (bool) ($this->config["show_proc_floating_text"] ?? true);
	}

	public function setProcFloatingTextVisible(Player $player, bool $visible) : void{
		$key = strtolower($player->getName());
		if($visible){
			unset($this->procTextHiddenPlayers[$key]);
			return;
		}

		$this->procTextHiddenPlayers[$key] = true;
	}

	public function isProcFloatingTextVisible(Player $player) : bool{
		return !isset($this->procTextHiddenPlayers[strtolower($player->getName())]);
	}

	/**
	 * @param list<AppliedEnchant> $applied
	 */
	private function writeAppliedEnchants(Item $item, array $applied) : void{
		$list = new ListTag([], NBT::TAG_Compound);
		foreach($applied as $entry){
			$list->push(CompoundTag::create()
				->setString("id", $entry->id)
				->setInt("lvl", max(1, $entry->level)));
		}

		$tag = $item->getNamedTag();
		if($applied === []){
			$tag->removeTag(self::ITEM_ENCHANTS_TAG);
		}else{
			$tag->setTag(self::ITEM_ENCHANTS_TAG, $list);
		}
		$item->setNamedTag($tag);
	}

	private function prependAppliedEnchantLore(Item $item, EnchantType $definition, int $level) : void{
		$existingLore = $item->getLore();
		$enchantName = TextFormat::clean(TextFormat::colorize($definition->name()));
		$preservedLore = [];
		foreach($existingLore as $line){
			$cleanLine = TextFormat::clean($line);
			if($cleanLine === $enchantName || str_starts_with($cleanLine, $enchantName . " ")){
				continue;
			}
			$preservedLore[] = $line;
		}

		$enchantLore = TextFormat::RESET . TextFormat::colorize($definition->name() . " &7" . $level);
		$item->setLore(array_merge([$enchantLore], $preservedLore));
	}

	/**
	 * @return list<array{enchant: EnchantType, level: int}>
	 */
	private function collectTriggerEntries(ProcContext $context) : array{
		$entries = [];
		foreach(array_merge([$context->sourceItem], $context->extraItems) as $item){
			foreach($this->getAppliedEnchants($item) as $applied){
				$enchant = $this->registry->get($applied->id);
				if($enchant === null || !$enchant->supportsTrigger($context->trigger)){
					continue;
				}

				$entries[] = [
					"enchant" => $enchant,
					"level" => min($applied->level, $enchant->maxLevel()),
				];
			}
		}

		usort($entries, static function(array $a, array $b) : int{
			$ea = $a["enchant"];
			$eb = $b["enchant"];
			$priority = $ea->priority() <=> $eb->priority();
			if($priority !== 0){
				return $priority;
			}
			$rarity = $eb->rarity()->weight() <=> $ea->rarity()->weight();
			if($rarity !== 0){
				return $rarity;
			}
			return $ea->id() <=> $eb->id();
		});

		return $entries;
	}

	private function startCooldown(Player $player, EnchantTrigger $trigger, EnchantType $enchant) : void{
		if($enchant->cooldownSeconds() <= 0.0){
			return;
		}

		$this->cooldowns[$this->cooldownKey($player, $trigger, $enchant->id())] = microtime(true) + $enchant->cooldownSeconds();
	}

	private function isOnCooldown(Player $player, EnchantTrigger $trigger, EnchantType $enchant) : bool{
		$key = $this->cooldownKey($player, $trigger, $enchant->id());
		$expiresAt = $this->cooldowns[$key] ?? null;
		if($expiresAt === null){
			return false;
		}
		if($expiresAt <= microtime(true)){
			unset($this->cooldowns[$key]);
			return false;
		}

		return true;
	}

	private function cooldownKey(Player $player, EnchantTrigger $trigger, string $id) : string{
		return strtolower($player->getUniqueId()->toString()) . ":" . $trigger->value . ":" . $id;
	}

	private function registerProc(Player $player, EnchantTrigger $trigger) : void{
		$key = strtolower($player->getUniqueId()->toString()) . ":" . $trigger->value;
		$now = microtime(true);
		$windowSeconds = max(1.0, (float) ($this->config["proc_fatigue_window_seconds"] ?? 4.0));
		$state = $this->procWindows[$key] ?? ["window_start" => $now, "procs" => 0];
		if(($now - (float) $state["window_start"]) > $windowSeconds){
			$state = ["window_start" => $now, "procs" => 0];
		}
		$state["procs"]++;
		$this->procWindows[$key] = $state;
	}

	private function getRecentProcCount(Player $player, EnchantTrigger $trigger) : int{
		$key = strtolower($player->getUniqueId()->toString()) . ":" . $trigger->value;
		$state = $this->procWindows[$key] ?? null;
		if($state === null){
			return 0;
		}
		$now = microtime(true);
		$windowSeconds = max(1.0, (float) ($this->config["proc_fatigue_window_seconds"] ?? 4.0));
		if(($now - (float) $state["window_start"]) > $windowSeconds){
			unset($this->procWindows[$key]);
			return 0;
		}
		return max(0, (int) $state["procs"]);
	}

	private function getProcFatigue(Player $player, EnchantTrigger $trigger) : float{
		$recent = $this->getRecentProcCount($player, $trigger);
		if($recent <= 0){
			return 1.0;
		}
		$perProcPenalty = min(0.25, max(0.01, (float) ($this->config["proc_fatigue_per_proc"] ?? 0.08)));
		return max(0.2, 1.0 - ($recent * $perProcPenalty));
	}

	/**
	 * @return array{item: Item, reward: ?Item, message: string}
	 */
	private function applyBlackScroll(Item $target) : array{
		$applied = $this->getAppliedEnchants($target);
		if($applied === []){
			throw new RuntimeException("This item has no enchants to strip");
		}

		$removeIndex = random_int(0, count($applied) - 1);
		$removed = $applied[$removeIndex];
		$remaining = [];
		foreach($applied as $index => $entry){
			if($index !== $removeIndex){
				$remaining[] = $entry;
			}
		}

		$newItem = clone $target;
		$this->writeAppliedEnchants($newItem, $remaining);
		$this->refreshItemEnchantLore($newItem, $remaining);
		$book = $this->createEnchantBook($removed->id, $removed->level);
		return [
			"item" => $newItem,
			"reward" => $book,
			"message" => "Black Scroll stripped " . $removed->id . " " . $removed->level . ".",
		];
	}

	/**
	 * @return array{item: Item, reward: ?Item, message: string}
	 */
	private function applyWhiteScroll(Item $target, int $stacks) : array{
		$newItem = clone $target;
		$tag = $newItem->getNamedTag();
		$current = max(0, $tag->getInt(self::WHITE_SCROLL_PROTECTION_TAG, 0));
		$next = $current + max(1, $stacks);
		$tag->setInt(self::WHITE_SCROLL_PROTECTION_TAG, $next);
		$newItem->setNamedTag($tag);
		return [
			"item" => $newItem,
			"reward" => null,
			"message" => "Added " . $stacks . " white-scroll protection stack(s). Total: " . $next . ".",
		];
	}

	/**
	 * @return array{item: Item, reward: ?Item, message: string}
	 */
	private function applyEnhancementOrb(Item $target) : array{
		$applied = $this->getAppliedEnchants($target);
		if($applied === []){
			throw new RuntimeException("This item has no enchants to enhance");
		}

		$candidates = [];
		foreach($applied as $entry){
			$enchant = $this->registry->get($entry->id);
			if($enchant !== null && $entry->level < $enchant->maxLevel()){
				$candidates[] = $entry;
			}
		}
		if($candidates === []){
			throw new RuntimeException("All enchants on this item are already max level");
		}

		$picked = $candidates[random_int(0, count($candidates) - 1)];
		$newItem = $this->applyEnchantToItem($target, $picked->id, $picked->level + 1);
		return [
			"item" => $newItem,
			"reward" => null,
			"message" => "Enhanced " . $picked->id . " to level " . ($picked->level + 1) . ".",
		];
	}

	/**
	 * @return array{item: Item, reward: ?Item, message: string}
	 */
	private function applyAscensionCore(Item $target) : array{
		$applied = $this->getAppliedEnchants($target);
		if($applied === []){
			throw new RuntimeException("This item has no enchants to upgrade");
		}

		$pick = null;
		foreach($applied as $entry){
			$enchant = $this->registry->get($entry->id);
			if($enchant === null || $entry->level >= $enchant->maxLevel()){
				continue;
			}
			if($pick === null || $entry->level < $pick->level){
				$pick = $entry;
			}
		}
		if($pick === null){
			throw new RuntimeException("All enchants on this item are already max level");
		}

		$newItem = $this->applyEnchantToItem($target, $pick->id, $pick->level + 1);
		return [
			"item" => $newItem,
			"reward" => null,
			"message" => "Ascension Core upgraded " . $pick->id . " to level " . ($pick->level + 1) . ".",
		];
	}

	/**
	 * @return array{item: Item, reward: ?Item, message: string}
	 */
	private function applyNullScroll(Item $target) : array{
		$applied = $this->getAppliedEnchants($target);
		if($applied === []){
			throw new RuntimeException("This item has no enchants to nullify");
		}

		$removeIndex = 0;
		$remove = $applied[0];
		foreach($applied as $index => $entry){
			if($entry->level < $remove->level || ($entry->level === $remove->level && $entry->id < $remove->id)){
				$removeIndex = $index;
				$remove = $entry;
			}
		}

		$remaining = [];
		foreach($applied as $index => $entry){
			if($index !== $removeIndex){
				$remaining[] = $entry;
			}
		}

		$newItem = clone $target;
		$this->writeAppliedEnchants($newItem, $remaining);
		$this->refreshItemEnchantLore($newItem, $remaining);
		return [
			"item" => $newItem,
			"reward" => $this->createEnchantBook($remove->id, $remove->level),
			"message" => "Null Scroll extracted " . $remove->id . " " . $remove->level . ".",
		];
	}

	/**
	 * @return array{item: Item, reward: ?Item, message: string}
	 */
	private function applyPurityCrystal(Item $target) : array{
		$applied = $this->getAppliedEnchants($target);
		$currentProtection = max(0, $target->getNamedTag()->getInt(self::WHITE_SCROLL_PROTECTION_TAG, 0));
		if($applied === [] && $currentProtection === 0){
			throw new RuntimeException("This item has no enchant data to purify");
		}

		$newItem = clone $target;
		$this->writeAppliedEnchants($newItem, []);
		$tag = $newItem->getNamedTag();
		$tag->removeTag(self::WHITE_SCROLL_PROTECTION_TAG);
		$newItem->setNamedTag($tag);
		$this->refreshItemEnchantLore($newItem, []);
		return [
			"item" => $newItem,
			"reward" => null,
			"message" => "Purity Crystal wiped all enchant and protection data from the item.",
		];
	}

	/**
	 * @return array{item: Item, reward: ?Item, message: string}
	 */
	private function applyChaosOrb(Item $target) : array{
		$applied = $this->getAppliedEnchants($target);
		if($applied === []){
			throw new RuntimeException("This item has no enchants to reroll");
		}

		$replaceIndex = random_int(0, count($applied) - 1);
		$replaced = $applied[$replaceIndex];
		$remaining = [];
		foreach($applied as $index => $entry){
			if($index !== $replaceIndex){
				$remaining[] = $entry;
			}
		}

		$candidates = [];
		foreach($this->registry->all() as $candidate){
			if($candidate->id() === $replaced->id || !$candidate->supportsItem($target)){
				continue;
			}

			$conflict = false;
			foreach($remaining as $entry){
				$existing = $this->registry->get($entry->id);
				if($candidate->conflictsWith($entry->id) || ($existing !== null && $existing->conflictsWith($candidate->id()))){
					$conflict = true;
					break;
				}
			}
			if(!$conflict){
				$candidates[] = $candidate;
			}
		}
		if($candidates === []){
			throw new RuntimeException("Chaos Orb found no valid reroll candidates for this item");
		}

		$picked = $candidates[random_int(0, count($candidates) - 1)];
		$remaining[] = new AppliedEnchant($picked->id(), min($replaced->level, $picked->maxLevel()));
		$newItem = clone $target;
		$this->writeAppliedEnchants($newItem, $remaining);
		$this->refreshItemEnchantLore($newItem, $remaining);
		return [
			"item" => $newItem,
			"reward" => null,
			"message" => "Chaos Orb rerolled " . $replaced->id . " into " . $picked->id() . ".",
		];
	}

	/**
	 * @return array{item: Item, reward: ?Item, message: string}
	 */
	private function applyBookmasterSeal(Item $target) : array{
		$data = $this->extractEnchantBook($target);
		if($data === null){
			throw new RuntimeException("Bookmaster Seal can only be applied to an enchant book");
		}

		$enchant = $this->registry->get($data["id"]);
		if($enchant === null){
			throw new RuntimeException("Invalid enchant book data");
		}
		if($data["level"] >= $enchant->maxLevel()){
			throw new RuntimeException("This enchant book is already at max level");
		}

		return [
			"item" => $this->createEnchantBook($data["id"], $data["level"] + 1),
			"reward" => null,
			"message" => "Bookmaster Seal increased " . $data["id"] . " book to level " . ($data["level"] + 1) . ".",
		];
	}

	/**
	 * @return array{item: Item, reward: ?Item, message: string}
	 */
	private function applyHeroicUpgrade(Item $target) : array{
		$module = $this->getCustomArmorModule();
		return [
			"item" => $module->upgradeHeroicArmor($target),
			"reward" => null,
			"message" => "Heroic Upgrade forged black heroic armor.",
		];
	}

	private function getCustomArmorModule() : CustomArmorModule{
		if($this->customArmorResolver === null){
			throw new RuntimeException("Custom armor module is not available");
		}

		$module = ($this->customArmorResolver)();
		if(!$module instanceof CustomArmorModule){
			throw new RuntimeException("Custom armor module is not available");
		}

		return $module;
	}

	private function activateVortexOrb(Player $player) : string{
		$this->enforceActiveUtilityCooldown($player, "vortex_orb", 14.0);
		$targets = $this->collectNearbyLiving($player, 6.0, 6);
		foreach($targets as $target){
			$dx = $player->getLocation()->x - $target->getLocation()->x;
			$dz = $player->getLocation()->z - $target->getLocation()->z;
			$distance = sqrt(($dx * $dx) + ($dz * $dz));
			if($distance <= 0.001){
				continue;
			}
			$target->setMotion(new Vector3(($dx / $distance) * 0.6, 0.16, ($dz / $distance) * 0.6));
			$target->attack(new EntityDamageByEntityEvent($player, $target, EntityDamageEvent::CAUSE_ENTITY_ATTACK, 1.8));
			ParticleFx::arc($target, $player, 90, 130, 255, 6, "utility-vortex-arc");
		}
		$this->playSoundFx($player, "vortex");
		$this->sendPersonalTimeShift($player, 18000);
		ParticleFx::pulse($player, 100, 140, 255, 9, 0.9, "utility-vortex-self", 0.05);
		return "Vortex Orb collapsed " . count($targets) . " nearby target(s).";
	}

	private function activateShockwaveBeacon(Player $player) : string{
		$this->enforceActiveUtilityCooldown($player, "shockwave_beacon", 16.0);
		$targets = $this->collectNearbyLiving($player, 7.0, 8);
		foreach($targets as $target){
			$dx = $target->getLocation()->x - $player->getLocation()->x;
			$dz = $target->getLocation()->z - $player->getLocation()->z;
			$distance = sqrt(($dx * $dx) + ($dz * $dz));
			if($distance <= 0.001){
				continue;
			}
			$target->setMotion(new Vector3(($dx / $distance) * 0.8, 0.26, ($dz / $distance) * 0.8));
			$target->attack(new EntityDamageByEntityEvent($player, $target, EntityDamageEvent::CAUSE_ENTITY_ATTACK, 2.4));
		}
		$this->playSoundFx($player, "shockwave");
		$this->sendPersonalTimeShift($player, 6000);
		ParticleFx::pulse($player, 255, 190, 100, 10, 1.1, "utility-shockwave-self", 0.05);
		return "Shockwave Beacon blasted " . count($targets) . " nearby target(s).";
	}

	private function activatePhaseCube(Player $player) : string{
		$this->enforceActiveUtilityCooldown($player, "phase_cube", 9.5);
		$direction = $player->getDirectionVector()->normalize()->multiply(1.3);
		$player->setMotion(new Vector3($direction->x, max(0.18, $direction->y + 0.12), $direction->z));
		$this->playSoundFx($player, "phase");
		$this->sendPersonalTimeShift($player, 18000);
		ParticleFx::pulse($player, 220, 120, 255, 8, 0.8, "utility-phase-self", 0.05);
		return "Phase Cube launched you forward.";
	}

	private function activateBloodSigil(Player $player) : string{
		$this->enforceActiveUtilityCooldown($player, "blood_sigil", 18.0);
		$before = $player->getHealth();
		$player->setHealth(min($player->getMaxHealth(), $player->getHealth() + 6.0));
		$healed = max(0.0, $player->getHealth() - $before);
		$this->playSoundFx($player, "blood");
		$this->sendPersonalTimeShift($player, 13000);
		ParticleFx::pulse($player, 255, 75, 95, 9, 0.85, "utility-blood-self", 0.05);
		return "Blood Sigil restored " . number_format($healed, 1) . " HP.";
	}

	private function activateStasisTotem(Player $player) : string{
		$this->enforceActiveUtilityCooldown($player, "stasis_totem", 15.0);
		$targets = $this->collectNearbyLiving($player, 5.5, 7);
		foreach($targets as $target){
			$target->setMotion(new Vector3(0.0, min(0.05, $target->getMotion()->y), 0.0));
			$target->attack(new EntityDamageByEntityEvent($player, $target, EntityDamageEvent::CAUSE_ENTITY_ATTACK, 1.2));
			ParticleFx::arc($player, $target, 110, 255, 235, 5, "utility-stasis-link");
		}
		$this->playSoundFx($player, "stasis");
		$this->sendPersonalTimeShift($player, 18000);
		ParticleFx::pulse($player, 100, 255, 235, 9, 0.95, "utility-stasis-self", 0.05);
		return "Stasis Totem disrupted " . count($targets) . " nearby target(s).";
	}

	private function activateGuardianIdol(Player $player) : string{
		$this->enforceActiveUtilityCooldown($player, "guardian_idol", 22.0);
		$targets = $this->collectNearbyLiving($player, 5.6, 5);
		foreach($targets as $target){
			$dx = $target->getLocation()->x - $player->getLocation()->x;
			$dz = $target->getLocation()->z - $player->getLocation()->z;
			$distance = sqrt(($dx * $dx) + ($dz * $dz));
			if($distance <= 0.001){
				continue;
			}
			$target->setMotion(new Vector3(($dx / $distance) * 0.58, 0.22, ($dz / $distance) * 0.58));
			$target->attack(new EntityDamageByEntityEvent($player, $target, EntityDamageEvent::CAUSE_MAGIC, 2.1));
			ParticleFx::arc($player, $target, 110, 245, 255, 6, "utility-guardian-idol-link");
		}
		$player->setHealth(min($player->getMaxHealth(), $player->getHealth() + 2.0));
		$this->playSoundFx($player, "guardian-idol");
		$this->sendPersonalTimeShift($player, 7000);
		ParticleFx::burst($player, 120, 245, 255, 12, 1.25, "utility-guardian-idol-burst", 0.05);
		ParticleFx::spiral($player, 120, 230, 255, 2, 18, 1.05, 1.15, "utility-guardian-idol-spiral", 0.05);
		return "Guardian Idol repelled " . count($targets) . " nearby target(s).";
	}

	private function activateVoidAnchor(Player $player) : string{
		$this->enforceActiveUtilityCooldown($player, "void_anchor", 20.0);
		$targets = $this->collectNearbyLiving($player, 5.8, 6);
		foreach($targets as $target){
			$dx = $player->getLocation()->x - $target->getLocation()->x;
			$dz = $player->getLocation()->z - $target->getLocation()->z;
			$distance = sqrt(($dx * $dx) + ($dz * $dz));
			if($distance <= 0.001){
				continue;
			}
			$target->setMotion(new Vector3(($dx / $distance) * 0.43, 0.08, ($dz / $distance) * 0.43));
			$target->attack(new EntityDamageByEntityEvent($player, $target, EntityDamageEvent::CAUSE_MAGIC, 1.6));
			ParticleFx::arc($target, $player, 170, 100, 255, 6, "utility-void-anchor-link");
		}
		$this->playSoundFx($player, "void-anchor");
		$this->sendPersonalTimeShift($player, 18000);
		ParticleFx::burst($player, 170, 100, 255, 12, 1.15, "utility-void-anchor-burst", 0.05, false);
		ParticleFx::spiral($player, 170, 100, 255, 2, 18, 1.05, 1.10, "utility-void-anchor-spiral", 0.05);
		return "Void Anchor collapsed " . count($targets) . " nearby target(s).";
	}

	/**
	 * @return array{message: string, consume: bool, updated_item: ?Item}
	 */
	private function activateChronoRelic(Player $player, Item $item) : array{
		$charge = $this->getChronoRelicCharge($item);
		if($charge < 30){
			throw new RuntimeException("Chrono Relic needs at least 30% charge (current: " . $charge . "%).");
		}

		$this->enforceActiveUtilityCooldown($player, self::CHRONO_RELIC_ID, 6.0);
		$remaining = $charge;
		if($charge >= 85){
			$targets = $this->collectNearbyLiving($player, 7.0, 10);
			foreach($targets as $target){
				$dx = $target->getLocation()->x - $player->getLocation()->x;
				$dz = $target->getLocation()->z - $player->getLocation()->z;
				$distance = sqrt(($dx * $dx) + ($dz * $dz));
				if($distance <= 0.001){
					continue;
				}
				$target->setMotion(new Vector3(($dx / $distance) * 0.95, 0.34, ($dz / $distance) * 0.95));
				$target->attack(new EntityDamageByEntityEvent($player, $target, EntityDamageEvent::CAUSE_ENTITY_ATTACK, 4.6));
				ParticleFx::arc($player, $target, 190, 120, 255, 7, "chrono-relic-omega");
			}
			$player->setHealth(min($player->getMaxHealth(), $player->getHealth() + 8.0));
			$this->playSoundFx($player, "chrono-omega");
			$this->sendPersonalTimeShift($player, 13000);
			ParticleFx::pulse($player, 210, 140, 255, 12, 1.2, "chrono-relic-omega-self", 0.05);
			$remaining = 0;
			$message = "Chrono Relic OMEGA surge detonated on " . count($targets) . " target(s).";
		}elseif($charge >= 55){
			$targets = $this->collectNearbyLiving($player, 5.6, 7);
			foreach($targets as $target){
				$dx = $player->getLocation()->x - $target->getLocation()->x;
				$dz = $player->getLocation()->z - $target->getLocation()->z;
				$distance = sqrt(($dx * $dx) + ($dz * $dz));
				if($distance <= 0.001){
					continue;
				}
				$target->setMotion(new Vector3(($dx / $distance) * 0.48, 0.2, ($dz / $distance) * 0.48));
				$target->attack(new EntityDamageByEntityEvent($player, $target, EntityDamageEvent::CAUSE_ENTITY_ATTACK, 3.2));
				ParticleFx::arc($target, $player, 170, 120, 255, 6, "chrono-relic-surge");
			}
			$direction = $player->getDirectionVector()->normalize()->multiply(0.85);
			$player->setMotion(new Vector3($direction->x, max(0.2, $direction->y + 0.14), $direction->z));
			$player->setHealth(min($player->getMaxHealth(), $player->getHealth() + 3.5));
			$this->playSoundFx($player, "chrono-surge");
			$this->sendPersonalTimeShift($player, 6000);
			ParticleFx::pulse($player, 200, 130, 255, 10, 1.0, "chrono-relic-surge-self", 0.05);
			$remaining = max(0, $charge - 55);
			$message = "Chrono Relic surge triggered with " . count($targets) . " target(s) caught.";
		}else{
			$direction = $player->getDirectionVector()->normalize()->multiply(1.6);
			$player->setMotion(new Vector3($direction->x, max(0.2, $direction->y + 0.16), $direction->z));
			$this->playSoundFx($player, "chrono-burst");
			$this->sendPersonalTimeShift($player, 18000);
			ParticleFx::pulse($player, 180, 130, 255, 9, 0.9, "chrono-relic-burst-self", 0.05);
			$remaining = max(0, $charge - 30);
			$message = "Chrono Relic burst dash activated.";
		}

		$updated = $this->setChronoRelicCharge($item, $remaining);
		return [
			"message" => $message . " Charge: " . $remaining . "%.",
			"consume" => false,
			"updated_item" => $updated,
		];
	}

	private function enforceActiveUtilityCooldown(Player $player, string $id, float $cooldownSeconds) : void{
		$key = strtolower($player->getUniqueId()->toString()) . ":active_item:" . $id;
		$now = microtime(true);
		$next = $this->cooldowns[$key] ?? 0.0;
		if($now < $next){
			throw new RuntimeException("That item is recharging for " . number_format($next - $now, 1) . "s.");
		}
		$this->cooldowns[$key] = $now + max(0.1, $cooldownSeconds);
	}

	/**
	 * @return list<Living>
	 */
	private function collectNearbyLiving(Player $player, float $radius, int $maxTargets) : array{
		$targets = [];
		foreach($player->getWorld()->getNearbyEntities($player->getBoundingBox()->expandedCopy($radius, $radius, $radius), $player) as $entity){
			if(!$entity instanceof Living){
				continue;
			}
			$targets[] = $entity;
			if(count($targets) >= $maxTargets){
				break;
			}
		}
		return $targets;
	}

	private function playSoundFx(Player $player, string $profile) : void{
		$world = $player->getWorld();
		$pos = $player->getLocation();
		switch($profile){
			case "vortex":
				$world->addSound($pos, new EndermanTeleportSound());
				$world->addSound($pos, new XpCollectSound());
				break;
			case "shockwave":
				$world->addSound($pos, new ExplodeSound());
				$world->addSound($pos, new TotemUseSound());
				break;
			case "phase":
				$world->addSound($pos, new EndermanTeleportSound());
				$world->addSound($pos, new XpLevelUpSound(120));
				break;
			case "blood":
				$world->addSound($pos, new TotemUseSound());
				$world->addSound($pos, new XpCollectSound());
				break;
			case "stasis":
				$world->addSound($pos, new XpLevelUpSound(90));
				break;
			case "guardian-idol":
				$world->addSound($pos, new TotemUseSound());
				$world->addSound($pos, new XpLevelUpSound(140));
				break;
			case "void-anchor":
				$world->addSound($pos, new EndermanTeleportSound());
				$world->addSound($pos, new XpLevelUpSound(100));
				break;
			case "chrono-omega":
				$world->addSound($pos, new ExplodeSound());
				$world->addSound($pos, new TotemUseSound());
				$world->addSound($pos, new XpLevelUpSound(200));
				break;
			case "chrono-surge":
				$world->addSound($pos, new EndermanTeleportSound());
				$world->addSound($pos, new XpLevelUpSound(150));
				break;
			case "chrono-burst":
				$world->addSound($pos, new EndermanTeleportSound());
				$world->addSound($pos, new XpCollectSound());
				break;
		}
	}

	private function sendPersonalTimeShift(Player $player, int $time) : void{
		$shiftedTime = max(0, $time % 24000);
		$player->getNetworkSession()->syncWorldTime($shiftedTime);
	}

	private function getChronoRelicCharge(Item $item) : int{
		$utilityTag = $item->getNamedTag()->getTag(self::UTILITY_TAG);
		if(!$utilityTag instanceof CompoundTag){
			return 0;
		}
		return max(0, min(100, $utilityTag->getInt("charge", 0)));
	}

	private function setChronoRelicCharge(Item $item, int $charge) : Item{
		$newItem = clone $item;
		$charge = max(0, min(100, $charge));
		$namedTag = $newItem->getNamedTag();
		$utilityTag = $namedTag->getTag(self::UTILITY_TAG);
		if(!$utilityTag instanceof CompoundTag){
			$utilityTag = CompoundTag::create()->setString("id", self::CHRONO_RELIC_ID);
		}
		$utilityTag->setInt("charge", $charge);
		$namedTag->setTag(self::UTILITY_TAG, $utilityTag);
		$newItem->setNamedTag($namedTag);
		$newItem->setLore([
			TextFormat::RESET . TextFormat::colorize("&7Build charge by fighting players."),
			TextFormat::RESET . TextFormat::colorize("&7Charge: &f" . $charge . "%"),
			TextFormat::RESET . TextFormat::colorize("&d30%: Burst Dash  &d55%: Surge  &d85%: OMEGA"),
			TextFormat::RESET . TextFormat::colorize("&7Right-click to unleash Chrono Relic power"),
		]);
		return $newItem;
	}

	/**
	 * @param list<AppliedEnchant> $applied
	 */
	private function refreshItemEnchantLore(Item $item, array $applied) : void{
		$nonEnchantLore = [];
		$enchantNames = [];
		foreach($this->registry->all() as $definition){
			$enchantNames[] = TextFormat::clean(TextFormat::colorize($definition->name()));
		}

		foreach($item->getLore() as $line){
			$cleanLine = TextFormat::clean($line);
			$matchesEnchantLore = false;
			foreach($enchantNames as $enchantName){
				if($cleanLine === $enchantName || str_starts_with($cleanLine, $enchantName . " ")){
					$matchesEnchantLore = true;
					break;
				}
			}
			if(!$matchesEnchantLore){
				$nonEnchantLore[] = $line;
			}
		}

		$enchantLore = [];
		foreach($applied as $entry){
			$definition = $this->registry->get($entry->id);
			if($definition !== null){
				$enchantLore[] = TextFormat::RESET . TextFormat::colorize($definition->name() . " &7" . $entry->level);
			}
		}

		$item->setLore(array_merge($enchantLore, $nonEnchantLore));
	}

	private function formatEnchantTargetLore(EnchantType $enchant) : string{
		$rawTargets = [];
		foreach(explode(",", $enchant->targetHint()) as $entry){
			$target = strtolower(trim($entry));
			if($target !== ""){
				$rawTargets[$target] = true;
			}
		}

		if(isset($rawTargets["any"])){
			return "Any Item";
		}

		if(isset($rawTargets["armor"]) && (isset($rawTargets["helmet"]) || isset($rawTargets["chestplate"]) || isset($rawTargets["leggings"]) || isset($rawTargets["boots"]))){
			unset($rawTargets["armor"]);
		}
		if(isset($rawTargets["weapon"]) && (isset($rawTargets["sword"]) || isset($rawTargets["axe"]) || isset($rawTargets["bow"]))){
			unset($rawTargets["weapon"]);
		}

		$labelMap = [
			"armor" => "Armor",
			"helmet" => "Helmet",
			"chestplate" => "Chestplate",
			"leggings" => "Leggings",
			"boots" => "Boots",
			"weapon" => "Weapons",
			"sword" => "Sword",
			"axe" => "Axe",
			"bow" => "Bow",
		];

		$labels = [];
		foreach($labelMap as $key => $label){
			if(isset($rawTargets[$key])){
				$labels[] = $label;
			}
		}

		if($labels === []){
			return "Compatible Gear";
		}

		return implode(", ", array_values($labels));
	}
}
