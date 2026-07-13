<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use function max;
use function min;
use function sqrt;

final class WatchtowerOverwatchEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "watchtower_overwatch",
			name: "&9✦ Watchtower Overwatch",
			rarity: EnchantRarity::ULTIMATE,
			maxLevel: 5,
			triggers: [EnchantTrigger::ON_ARMOR_TICK],
			baseProcChance: 1.0,
			procChancePerLevel: 0.0,
			cooldownSeconds: 3.3,
			description: "Marks the closest raider with a surveillance beam that chips health and keeps rushers visible under pressure.",
			applicableTargets: ["armor", "helmet"],
			priority: 20,
			settings: [
				"radius" => 6.0,
				"damage" => 1.2,
			]
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		$actor = $context->actor;
		$closest = $this->findClosestTarget($actor, max(2.5, (float) $this->setting("radius", 6.0)));
		if($closest === null){
			return 0.0;
		}

		return 1.0 + (($level - 1) * 0.05);
	}

	public function proc(ProcContext $context, int $level, array $runtime = []) : void{
		$actor = $context->actor;
		$target = $this->findClosestTarget($actor, max(2.5, (float) $this->setting("radius", 6.0)));
		if($target === null){
			return;
		}

		$damage = max(0.4, (float) $this->setting("damage", 1.2)) + (($level - 1) * 0.28);
		$target->attack(new EntityDamageByEntityEvent($actor, $target, EntityDamageEvent::CAUSE_MAGIC, min(3.2, $damage)));
		ParticleFx::arc($actor, $target, 90, 170, 255, 7 + min(2, $level), "watchtower-overwatch");
		ParticleFx::pulse($actor, 70, 120, 255, 6 + $level, 0.86, "watchtower-overwatch-core", 0.18);
		ParticleFx::burst($target, 110, 180, 255, 8 + $level, 0.95, "watchtower-overwatch-impact", 0.18, false);
		ParticleFx::spiral($actor, 80, 140, 255, 1, 12 + $level, 0.85, 0.85, "watchtower-overwatch-spiral", 0.18);
	}

	private function findClosestTarget(Living $actor, float $radius) : ?Living{
		$closest = null;
		$closestDistance = null;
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

			if($closestDistance === null || $distance < $closestDistance){
				$closest = $entity;
				$closestDistance = $distance;
			}
		}

		return $closest;
	}
}