<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use function max;
use function min;

final class ExecutionerEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "executioner",
			name: "&c✦ Executioner",
			rarity: EnchantRarity::LEGENDARY,
			maxLevel: 5,
			triggers: [EnchantTrigger::ON_HIT],
			baseProcChance: 0.14,
			procChancePerLevel: 0.035,
			cooldownSeconds: 0.75,
			description: "Lethal threshold trigger - amplifies damage against weakened targets as a finisher matrix.",
			applicableTargets: ["weapon", "sword", "axe"],
			priority: 50,
			settings: [
				"threshold_health" => 8.0,
				"base_bonus_damage" => 1.2,
				"bonus_per_level" => 0.45,
				"max_bonus_damage" => 5.5,
			]
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent){
			return 0.5;
		}
		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return 0.5;
		}
		$threshold = max(1.0, (float) $this->setting("threshold_health", 8.0));
		$ratio = 1.0 - min(1.0, max(0.0, $victim->getHealth() / $threshold));
		return 0.8 + ($ratio * 1.3) + (($level - 1) * 0.04);
	}

	public function proc(ProcContext $context, int $level, array $runtime = []) : void{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent){
			return;
		}
		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return;
		}

		$threshold = max(0.0, (float) $this->setting("threshold_health", 8.0));
		if($victim->getHealth() > $threshold){
			return;
		}

		$bonus = (float) $this->setting("base_bonus_damage", 1.2) + (($level - 1) * (float) $this->setting("bonus_per_level", 0.45));
		$bonus = min(max(0.0, (float) $this->setting("max_bonus_damage", 5.5)), max(0.0, $bonus));
		$event->setBaseDamage($event->getBaseDamage() + $bonus);
		ParticleFx::pulse($victim, 255, 64, 64, 8 + $level, 0.75 + ($level * 0.05), "executioner-hit");
	}
}
