<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\math\Vector3;
use function max;

final class PhasewalkerEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "phasewalker",
			name: "&d✦ Phasewalker",
			rarity: EnchantRarity::ELITE,
			maxLevel: 3,
			triggers: [EnchantTrigger::ON_USE],
			baseProcChance: 1.0,
			procChancePerLevel: 0.0,
			cooldownSeconds: 10.0,
			description: "Dimensional stride matrix - enables instant tactical repositioning for gap-closing or tactical disengagement.",
			applicableTargets: ["armor", "boots"],
			priority: 90,
			settings: [
				"horizontal" => 1.25,
				"horizontal_per_level" => 0.12,
				"vertical" => 0.35,
			]
		);
	}

	public function proc(ProcContext $context, int $level, array $runtime = []) : void{
		$horizontal = max(0.3, (float) $this->setting("horizontal", 1.25));
		$vertical = (float) $this->setting("vertical", 0.35);
		$horizontal += max(0.0, (($level - 1) * (float) $this->setting("horizontal_per_level", 0.12)));
		ParticleFx::pulse($context->actor, 180, 110, 255, 6 + $level, 0.55, "phasewalker-start");
		$direction = $context->actor->getDirectionVector()->normalize()->multiply($horizontal);
		$context->actor->setMotion(new Vector3($direction->x, $vertical, $direction->z));
		ParticleFx::pulse($context->actor, 235, 170, 255, 8 + $level, 0.95, "phasewalker-end");
	}
}
