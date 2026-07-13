<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\math\Vector3;
use function max;
use function min;
use function sqrt;

final class LastStandMatrixEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "last_stand_matrix",
			name: "&e✦ Last Stand Matrix",
			rarity: EnchantRarity::COSMIC,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_DAMAGED],
			baseProcChance: 0.14,
			procChancePerLevel: 0.03,
			cooldownSeconds: 4.4,
			description: "Dimensional stabilizer - critical health activates damage absorption with directional repulsion.",
			applicableTargets: ["armor", "helmet", "chestplate"],
			priority: 26,
			settings: [
				"health_threshold_percent" => 0.30,
				"damage_reduction" => 0.26,
				"repel_strength" => 0.54,
			]
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		$ratio = $context->actor->getHealth() / max(1.0, $context->actor->getMaxHealth());
		$threshold = min(0.95, max(0.05, (float) $this->setting("health_threshold_percent", 0.30)));
		if($ratio > $threshold){
			return 0.2;
		}
		$panic = 1.0 - min(1.0, max(0.0, $ratio / $threshold));
		return 1.0 + ($panic * 1.4) + (($level - 1) * 0.05);
	}

	public function proc(ProcContext $context, int $level, array $runtime = []) : void{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent){
			return;
		}
		$attacker = $event->getDamager();
		if(!$attacker instanceof Living){
			return;
		}

		$actor = $context->actor;
		$threshold = min(0.95, max(0.05, (float) $this->setting("health_threshold_percent", 0.30)));
		if(($actor->getHealth() / max(1.0, $actor->getMaxHealth())) > $threshold){
			return;
		}

		$reduction = min(0.68, max(0.0, (float) $this->setting("damage_reduction", 0.26)) + (($level - 1) * 0.04));
		$event->setBaseDamage($event->getBaseDamage() * (1.0 - $reduction));

		$dx = $attacker->getLocation()->x - $actor->getLocation()->x;
		$dz = $attacker->getLocation()->z - $actor->getLocation()->z;
		$distance = sqrt(($dx * $dx) + ($dz * $dz));
		if($distance > 0.001){
			$repel = max(0.2, (float) $this->setting("repel_strength", 0.54)) + (($level - 1) * 0.06);
			$attacker->setMotion(new Vector3(($dx / $distance) * $repel, 0.22, ($dz / $distance) * $repel));
		}
		ParticleFx::pulse($actor, 255, 220, 110, 8 + $level, 0.85, "last-stand");
	}
}
