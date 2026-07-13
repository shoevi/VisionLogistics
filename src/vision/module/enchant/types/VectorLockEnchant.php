<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\math\Vector3;
use function max;
use function min;
use function sqrt;

final class VectorLockEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "vector_lock",
			name: "&9✦ Vector Lock",
			rarity: EnchantRarity::COSMIC,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_HIT],
			baseProcChance: 0.10,
			procChancePerLevel: 0.03,
			cooldownSeconds: 3.6,
			description: "Momentum converter - harvests enemy kinetic energy to generate burst damage with trajectory stabilization.",
			applicableTargets: ["weapon", "sword", "axe"],
			priority: 45,
			settings: [
				"base_bonus_damage" => 0.8,
				"velocity_scale" => 6.5,
				"max_bonus_damage" => 6.0,
				"lock_strength" => 0.15,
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

		$motion = $victim->getMotion();
		$speed = sqrt(($motion->x * $motion->x) + ($motion->z * $motion->z));
		return 0.8 + min(1.2, ($speed * 2.4)) + (($level - 1) * 0.04);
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

		$motion = $victim->getMotion();
		$speed = sqrt(($motion->x * $motion->x) + ($motion->z * $motion->z));
		$bonus = (float) $this->setting("base_bonus_damage", 0.8) + ($speed * (float) $this->setting("velocity_scale", 6.5)) + (($level - 1) * 0.35);
		$bonus = min(max(0.0, (float) $this->setting("max_bonus_damage", 6.0)), max(0.0, $bonus));
		$event->setBaseDamage($event->getBaseDamage() + $bonus);

		$lockStrength = min(0.4, max(0.05, (float) $this->setting("lock_strength", 0.15)) + (($level - 1) * 0.03));
		$victim->setMotion(new Vector3($motion->x * $lockStrength, max(0.08, $motion->y * 0.45), $motion->z * $lockStrength));
		ParticleFx::pulse($victim, 80, 180, 255, 7 + $level, 0.7 + ($level * 0.04), "vector-lock");
	}
}
