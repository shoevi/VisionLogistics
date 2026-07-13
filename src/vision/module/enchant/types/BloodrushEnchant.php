<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\math\Vector3;
use function floor;
use function max;
use function min;

final class BloodrushEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "bloodrush",
			name: "&a✦ Bloodrush",
			rarity: EnchantRarity::ELITE,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_KILL],
			baseProcChance: 1.0,
			procChancePerLevel: 0.0,
			cooldownSeconds: 5.0,
			description: "Vital essence extraction - harvests kinetic energy from eliminations to amplify vitality and propel momentum.",
			applicableTargets: ["weapon", "sword", "axe"],
			priority: 80,
			conflicts: ["lifeline"],
			settings: [
				"heal_base" => 2.4,
				"heal_per_level" => 0.45,
				"momentum_base" => 0.55,
				"momentum_per_level" => 0.08,
			]
		);
	}

	public function proc(ProcContext $context, int $level, array $runtime = []) : void{
		$heal = max(0.1, (float) $this->setting("heal_base", 2.4)) + (($level - 1) * max(0.0, (float) $this->setting("heal_per_level", 0.45)));
		$actor = $context->actor;
		$actor->setHealth(min($actor->getMaxHealth(), $actor->getHealth() + $heal));
		$momentum = max(0.2, (float) $this->setting("momentum_base", 0.55)) + (($level - 1) * max(0.0, (float) $this->setting("momentum_per_level", 0.08)));
		$direction = $actor->getDirectionVector()->normalize()->multiply($momentum);
		$actor->setMotion(new Vector3($direction->x, max(0.15, $direction->y + 0.12), $direction->z));
		ParticleFx::pulse($actor, 255, 70, 90, 8 + max(0, (int) floor(($level - 1) / 2)), 0.75 + ($level * 0.04), "bloodrush-surge");
	}
}
