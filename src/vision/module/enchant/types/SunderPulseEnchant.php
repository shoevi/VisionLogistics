<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use function max;
use function min;

final class SunderPulseEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "sunder_pulse",
			name: "&6✦ Sunder Pulse",
			rarity: EnchantRarity::LEGENDARY,
			maxLevel: 5,
			triggers: [EnchantTrigger::ON_HIT],
			baseProcChance: 0.12,
			procChancePerLevel: 0.03,
			cooldownSeconds: 2.2,
			description: "Kinetic rupture mechanism - penetrates fortifications with cascading anti-tank devastation.",
			applicableTargets: ["axe"],
			priority: 54,
			settings: [
				"base_bonus_damage" => 0.75,
				"missing_health_scale" => 0.09,
				"max_bonus_damage" => 6.2,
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
			return 0.55;
		}
		$missingRatio = 1.0 - min(1.0, max(0.0, $victim->getHealth() / max(1.0, $victim->getMaxHealth())));
		return 0.8 + min(1.1, $missingRatio * 1.5) + (($level - 1) * 0.03);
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

		$missing = max(0.0, $victim->getMaxHealth() - $victim->getHealth());
		$bonus = max(0.0, (float) $this->setting("base_bonus_damage", 0.75));
		$bonus += $missing * max(0.0, (float) $this->setting("missing_health_scale", 0.09));
		$bonus += ($level - 1) * 0.24;
		$bonus = min(max(0.0, (float) $this->setting("max_bonus_damage", 6.2)), $bonus);
		$event->setBaseDamage($event->getBaseDamage() + $bonus);
		ParticleFx::pulse($victim, 255, 180, 70, 7 + $level, 0.74 + ($level * 0.04), "sunder-pulse");
	}
}
