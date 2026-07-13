<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\math\Vector3;
use function max;
use function min;
use function sqrt;

final class RampartTotemEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "rampart_totem",
			name: "&6✦ Rampart Totem",
			rarity: EnchantRarity::COSMIC,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_DAMAGED],
			baseProcChance: 0.14,
			procChancePerLevel: 0.03,
			cooldownSeconds: 5.0,
			description: "Drops a totemic shockwave when you are collapsed on, cutting burst and blasting nearby raiders off your hold point.",
			applicableTargets: ["armor", "leggings", "chestplate"],
			priority: 22,
			settings: [
				"damage_reduction" => 0.16,
				"radius" => 4.4,
				"push_strength" => 0.38,
				"heal" => 0.8,
			]
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		$actor = $context->actor;
		$nearby = 0;
		foreach($actor->getWorld()->getNearbyEntities($actor->getBoundingBox()->expandedCopy(4.8, 3.0, 4.8), $actor) as $entity){
			if($entity instanceof Living){
				$nearby++;
			}
		}

		if($nearby === 0){
			return 0.35;
		}

		$healthRatio = $actor->getHealth() / max(1.0, $actor->getMaxHealth());
		return 0.95 + min(1.1, $nearby * 0.22) + ((1.0 - $healthRatio) * 0.8) + (($level - 1) * 0.04);
	}

	public function proc(ProcContext $context, int $level, array $runtime = []) : void{
		$event = $context->getEvent();
		if($event instanceof EntityDamageByEntityEvent){
			$reduction = max(0.0, (float) $this->setting("damage_reduction", 0.16)) + (($level - 1) * 0.03);
			$event->setBaseDamage($event->getBaseDamage() * (1.0 - min(0.54, $reduction)));
		}

		$actor = $context->actor;
		$radius = max(2.0, (float) $this->setting("radius", 4.4));
		$push = max(0.12, (float) $this->setting("push_strength", 0.38)) + (($level - 1) * 0.05);
		$hits = 0;
		foreach($actor->getWorld()->getNearbyEntities($actor->getBoundingBox()->expandedCopy($radius, $radius, $radius), $actor) as $entity){
			if(!$entity instanceof Living){
				continue;
			}

			$dx = $entity->getLocation()->x - $actor->getLocation()->x;
			$dz = $entity->getLocation()->z - $actor->getLocation()->z;
			$distance = sqrt(($dx * $dx) + ($dz * $dz));
			if($distance <= 0.001 || $distance > $radius){
				continue;
			}

			$entity->setMotion(new Vector3(($dx / $distance) * $push, 0.24, ($dz / $distance) * $push));
			$hits++;
		}

		if($hits > 0){
			$heal = max(0.1, (float) $this->setting("heal", 0.8)) + (($level - 1) * 0.18);
			$actor->setHealth(min($actor->getMaxHealth(), $actor->getHealth() + min(2.6, $heal)));
		}

		ParticleFx::pulse($actor, 255, 185, 70, 9 + min(5, $hits + $level), 1.05, "rampart-totem", 0.18);
		ParticleFx::burst($actor, 255, 180, 65, 12 + min(4, $hits), 1.35, "rampart-totem-burst", 0.18);
		ParticleFx::infernoRing($actor, 10 + $level, 1.10 + ($hits * 0.05), "rampart-totem-ring", 0.16);
		ParticleFx::spiral($actor, 255, 210, 110, 2, 16 + ($level * 2), 1.05, 1.1, "rampart-totem-spiral", 0.18);
	}
}