<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\math\Vector3;
use function max;
use function min;
use function sqrt;

final class ParadoxVeilEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "paradox_veil",
			name: "&d✦ Paradox Veil",
			rarity: EnchantRarity::COSMIC,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_DAMAGED],
			baseProcChance: 0.12,
			procChancePerLevel: 0.03,
			cooldownSeconds: 4.8,
			description: "Dimensional distortion field - deflects attacker momentum while absorbing incoming kinetic force.",
			applicableTargets: ["armor"],
			priority: 35,
			settings: [
				"damage_reduction" => 0.18,
				"damage_reduction_per_level" => 0.03,
				"shear_strength" => 0.9,
			]
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent){
			return 0.5;
		}
		$damager = $event->getDamager();
		if(!$damager instanceof Living){
			return 0.6;
		}

		$motion = $damager->getMotion();
		$speed = sqrt(($motion->x * $motion->x) + ($motion->z * $motion->z));
		return 0.9 + min(1.1, ($speed * 2.0)) + (($level - 1) * 0.05);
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
		$reduction = max(0.0, (float) $this->setting("damage_reduction", 0.18)) + (($level - 1) * max(0.0, (float) $this->setting("damage_reduction_per_level", 0.03)));
		$reduction = min(0.6, $reduction);
		$event->setBaseDamage($event->getBaseDamage() * (1.0 - $reduction));
		$event->setKnockBack(max(0.0, $event->getKnockBack() * 0.45));

		$deltaX = $attacker->getLocation()->x - $actor->getLocation()->x;
		$deltaZ = $attacker->getLocation()->z - $actor->getLocation()->z;
		$distance = sqrt(($deltaX * $deltaX) + ($deltaZ * $deltaZ));
		if($distance <= 0.001){
			return;
		}
		$normX = $deltaX / $distance;
		$normZ = $deltaZ / $distance;
		$shearStrength = max(0.1, (float) $this->setting("shear_strength", 0.9)) + (($level - 1) * 0.08);
		$sideX = -$normZ * $shearStrength;
		$sideZ = $normX * $shearStrength;
		$attacker->setMotion(new Vector3($sideX, 0.2, $sideZ));
		ParticleFx::pulse($actor, 190, 130, 255, 7 + $level, 0.72 + ($level * 0.05), "paradox-self");
		ParticleFx::arc($actor, $attacker, 230, 170, 255, 5 + min(3, $level), "paradox-shear");
	}
}
