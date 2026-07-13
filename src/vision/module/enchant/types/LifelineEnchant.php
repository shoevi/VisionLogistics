<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\event\entity\EntityDamageByEntityEvent;
use function max;
use function min;

final class LifelineEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "lifeline",
			name: "&b✦ Lifeline",
			rarity: EnchantRarity::COSMIC,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_DAMAGED],
			baseProcChance: 0.18,
			procChancePerLevel: 0.04,
			cooldownSeconds: 12.0,
			description: "Vitality sentinel - activates emergency restoration with sustained resilience at critical thresholds.",
			applicableTargets: ["armor"],
			priority: 20,
			conflicts: ["bloodrush"],
			settings: [
				"health_threshold_percent" => 0.34,
				"damage_reduction" => 0.22,
				"damage_reduction_per_level" => 0.035,
				"clutch_heal" => 1.2,
				"heal_per_level" => 0.35,
			]
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		$actor = $context->actor;
		$hpRatio = $actor->getHealth() / max(1.0, $actor->getMaxHealth());
		$threshold = min(0.95, max(0.05, (float) $this->setting("health_threshold_percent", 0.34)));
		if($hpRatio > $threshold){
			return 0.2;
		}

		$panic = 1.0 - min(1.0, max(0.0, $hpRatio / $threshold));
		return 1.0 + ($panic * 1.4) + (($level - 1) * 0.05);
	}

	public function proc(ProcContext $context, int $level, array $runtime = []) : void{
		$actor = $context->actor;
		$threshold = min(0.95, max(0.05, (float) $this->setting("health_threshold_percent", 0.34)));
		$current = $actor->getHealth() / max(1.0, $actor->getMaxHealth());
		if($current > $threshold){
			return;
		}

		$event = $context->getEvent();
		if($event instanceof EntityDamageByEntityEvent){
			$reduction = max(0.0, (float) $this->setting("damage_reduction", 0.22)) + (($level - 1) * max(0.0, (float) $this->setting("damage_reduction_per_level", 0.035)));
			$reduction = min(0.65, $reduction);
			$event->setBaseDamage($event->getBaseDamage() * (1.0 - $reduction));
		}

		$heal = max(0.1, (float) $this->setting("clutch_heal", 1.2)) + (($level - 1) * max(0.0, (float) $this->setting("heal_per_level", 0.35)));
		$actor->setHealth(min($actor->getMaxHealth(), $actor->getHealth() + $heal));
		ParticleFx::pulse($actor, 90, 220, 255, 8 + $level, 0.8 + ($level * 0.04), "lifeline-clutch");
	}
}
