<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\math\Vector3;
use function max;

final class BlinkstepEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "blinkstep",
			name: "&d✦ Blinkstep",
			rarity: EnchantRarity::ELITE,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_MOVE],
			baseProcChance: 0.08,
			procChancePerLevel: 0.025,
			cooldownSeconds: 1.7,
			description: "Phase-displacement micro-traversal - generates momentum spikes that accelerate your vector trajectory during movement.",
			applicableTargets: ["armor", "boots"],
			priority: 76,
			settings: [
				"dash_strength" => 0.3,
				"lift" => 0.07,
			]
		);
	}

	public function proc(ProcContext $context, int $level, array $runtime = []) : void{
		$actor = $context->actor;
		$dash = max(0.12, (float) $this->setting("dash_strength", 0.3)) + (($level - 1) * 0.05);
		$lift = max(0.01, (float) $this->setting("lift", 0.07));
		$direction = $actor->getDirectionVector()->normalize()->multiply($dash);
		$actor->setMotion(new Vector3($direction->x, max($lift, $actor->getMotion()->y), $direction->z));
		ParticleFx::pulse($actor, 220, 120, 255, 6 + $level, 0.65, "blinkstep");
	}
}
