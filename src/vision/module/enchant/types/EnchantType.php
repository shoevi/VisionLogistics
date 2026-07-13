<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use InvalidArgumentException;
use pocketmine\inventory\ArmorInventory;
use pocketmine\item\Armor;
use pocketmine\item\Axe;
use pocketmine\item\Bow;
use pocketmine\item\Item;
use pocketmine\item\Sword;
use function array_fill_keys;
use function array_map;
use function array_key_exists;
use function array_unique;
use function array_values;
use function implode;
use function in_array;
use function max;
use function min;
use function strtolower;
use function trim;

abstract class EnchantType{
	/**
	 * Core enchantment type definition framework.
	 * 
	 * Enchants are advanced combat modifiers triggered by specific in-game events (ON_HIT, ON_DAMAGED, ON_MOVE, etc).
	 * Each enchant has:
	 * - Proc Chance: Base chance + per-level scaling to trigger on event
	 * - Scenario Score: Context-adaptive multiplier (damage scaling, health %, positioning, etc)
	 * - Cooldown: Mandatory delay between sequential procs to prevent cascading abuse
	 * - Conflicts: Enchants that cannot coexist on the same item
	 * - Priority: Execution order when multiple enchants proc simultaneously
	 *
	 * @param list<EnchantTrigger> $triggers
	 * @param list<string> $conflicts
	 * @param array<string, mixed> $settings
	 */
	public function __construct(
		private string $id,
		private string $name,
		private EnchantRarity $rarity,
		private int $maxLevel,
		private array $triggers,
		private float $baseProcChance,
		private float $procChancePerLevel,
		private float $cooldownSeconds,
		private string $description = "",
		private array $applicableTargets = ["any"],
		private int $priority = 100,
		private array $conflicts = [],
		private array $settings = []
	){
		$this->id = strtolower(trim($this->id));
		$this->name = trim($this->name);
		$this->maxLevel = max(1, $this->maxLevel);
		$this->baseProcChance = min(1.0, max(0.0, $this->baseProcChance));
		$this->procChancePerLevel = min(1.0, max(0.0, $this->procChancePerLevel));
		$this->cooldownSeconds = max(0.0, $this->cooldownSeconds);
		$this->description = trim($this->description);
		$this->applicableTargets = array_values(array_unique(array_map(static fn(string $entry) : string => strtolower(trim($entry)), $this->applicableTargets)));
		if($this->applicableTargets === []){
			$this->applicableTargets = ["any"];
		}
		$this->priority = max(0, $this->priority);
		$this->conflicts = array_keys(array_fill_keys($this->conflicts, true));

		if($this->id === ""){
			throw new InvalidArgumentException("Enchant id cannot be empty");
		}
		if($this->name === ""){
			throw new InvalidArgumentException("Enchant name cannot be empty");
		}
		if($this->triggers === []){
			throw new InvalidArgumentException("Enchant '{$this->id}' requires at least one trigger");
		}
	}

	public function id() : string{
		return $this->id;
	}

	public function name() : string{
		return $this->name;
	}

	public function rarity() : EnchantRarity{
		return $this->rarity;
	}

	public function maxLevel() : int{
		return $this->maxLevel;
	}

	public function cooldownSeconds() : float{
		return $this->cooldownSeconds;
	}

	public function description() : string{
		return $this->description;
	}

	public function targetHint() : string{
		return implode(", ", $this->applicableTargets);
	}

	public function priority() : int{
		return $this->priority;
	}

	public function supportsTrigger(EnchantTrigger $trigger) : bool{
		return in_array($trigger, $this->triggers, true);
	}

	/**
	 * @return list<EnchantTrigger>
	 */
	public function triggers() : array{
		return $this->triggers;
	}

	/**
	 * @return list<string>
	 */
	public function applicableTargets() : array{
		return $this->applicableTargets;
	}

	public function conflictsWith(string $enchantId) : bool{
		$enchantId = strtolower(trim($enchantId));
		return $enchantId !== "" && in_array($enchantId, $this->conflicts, true);
	}

	public function chanceForLevel(int $level) : float{
		$level = max(1, min($this->maxLevel, $level));
		return min(1.0, max(0.0, $this->baseProcChance + (($level - 1) * $this->procChancePerLevel)));
	}

	public function setting(string $key, mixed $default = null) : mixed{
		return array_key_exists($key, $this->settings) ? $this->settings[$key] : $default;
	}

	public function supportsItem(Item $item) : bool{
		foreach($this->applicableTargets as $target){
			if($target === "any"){
				return true;
			}
			if($target === "armor" && $item instanceof Armor){
				return true;
			}
			if($target === "helmet" && $item instanceof Armor && $item->getArmorSlot() === ArmorInventory::SLOT_HEAD){
				return true;
			}
			if($target === "chestplate" && $item instanceof Armor && $item->getArmorSlot() === ArmorInventory::SLOT_CHEST){
				return true;
			}
			if($target === "leggings" && $item instanceof Armor && $item->getArmorSlot() === ArmorInventory::SLOT_LEGS){
				return true;
			}
			if($target === "boots" && $item instanceof Armor && $item->getArmorSlot() === ArmorInventory::SLOT_FEET){
				return true;
			}
			if($target === "weapon" && ($item instanceof Sword || $item instanceof Axe || $item instanceof Bow)){
				return true;
			}
			if($target === "sword" && $item instanceof Sword){
				return true;
			}
			if($target === "axe" && $item instanceof Axe){
				return true;
			}
			if($target === "bow" && $item instanceof Bow){
				return true;
			}
		}

		return false;
	}

	/**
	 * Higher score amplifies effective proc chance, lower score dampens it.
	 */
	public function scenarioScore(ProcContext $context, int $level) : float{
		return 1.0;
	}

	/**
	 * @param array<string, mixed> $runtime
	 */
	public function shouldProc(ProcContext $context, int $level, float $roll, array $runtime = []) : bool{
		$chance = $this->chanceForLevel($level);
		$score = max(0.25, min(2.25, $this->scenarioScore($context, $level)));
		$fatigue = max(0.2, min(1.0, (float) ($runtime["proc_fatigue"] ?? 1.0)));
		$effective = min(0.98, max(0.0, $chance * $score * $fatigue));
		return $roll <= $effective;
	}

	/**
	 * @param array<string, mixed> $runtime
	 */
	abstract public function proc(ProcContext $context, int $level, array $runtime = []) : void;
}
