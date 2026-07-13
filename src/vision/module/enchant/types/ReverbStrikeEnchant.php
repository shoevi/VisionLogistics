<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\math\Vector3;
use function max;
use function min;
use function sqrt;

final class ReverbStrikeEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "reverb_strike",
			name: "&b✦ Reverb Strike",
			rarity: EnchantRarity::ELITE,
			maxLevel: 5,
			triggers: [EnchantTrigger::ON_HIT],
			baseProcChance: 0.13,
			procChancePerLevel: 0.03,
			cooldownSeconds: 1.9,
			description: "Impact resonance system - generates offensive reverberation with directional momentum application.",
			applicableTargets: ["sword", "axe"],
			priority: 52,
			settings: [
				"base_bonus_damage" => 0.7,
				"knock_strength" => 0.36,
			]
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent){
			return 0.45;
		}
		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return 0.5;
		}
		$motion = $victim->getMotion();
		$speed = sqrt(($motion->x * $motion->x) + ($motion->z * $motion->z));
		return 0.82 + min(0.9, $speed * 1.6) + (($level - 1) * 0.03);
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

		$bonus = max(0.0, (float) $this->setting("base_bonus_damage", 0.7)) + (($level - 1) * 0.32);
		$event->setBaseDamage($event->getBaseDamage() + $bonus);

		$dx = $victim->getLocation()->x - $context->actor->getLocation()->x;
		$dz = $victim->getLocation()->z - $context->actor->getLocation()->z;
		$distance = sqrt(($dx * $dx) + ($dz * $dz));
		if($distance > 0.001){
			$strength = max(0.1, min(1.1, (float) $this->setting("knock_strength", 0.36) + (($level - 1) * 0.05)));
			$victim->setMotion(new Vector3(($dx / $distance) * $strength, 0.18, ($dz / $distance) * $strength));
		}
		ParticleFx::pulse($victim, 110, 230, 255, 7 + $level, 0.7 + ($level * 0.04), "reverb-strike");
	}
}
