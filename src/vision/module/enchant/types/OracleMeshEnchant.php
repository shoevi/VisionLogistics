<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use function max;
use function sqrt;

final class OracleMeshEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "oracle_mesh",
			name: "&d✦ Oracle Mesh",
			rarity: EnchantRarity::ULTIMATE,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_ARMOR_TICK],
			baseProcChance: 1.0,
			procChancePerLevel: 0.0,
			cooldownSeconds: 3.0,
			description: "Surveillance lattice that triangulates the closest rusher and forks overwatch beams through nearby support.",
			applicableTargets: ["armor", "helmet"],
			priority: 19,
			settings: [
				"radius" => 6.2,
				"primary_damage" => 1.5,
				"fork_damage" => 0.9,
				"fork_radius" => 3.0,
			]
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		return $this->findClosestTarget($context->actor, max(2.5, (float) $this->setting("radius", 6.2))) === null ? 0.0 : 1.0 + (($level - 1) * 0.04);
	}

	public function proc(ProcContext $context, int $level, array $runtime = []) : void{
		$actor = $context->actor;
		$target = $this->findClosestTarget($actor, max(2.5, (float) $this->setting("radius", 6.2)));
		if($target === null){
			return;
		}

		$primary = max(0.2, (float) $this->setting("primary_damage", 1.5)) + (($level - 1) * 0.22);
		$target->attack(new EntityDamageByEntityEvent($actor, $target, EntityDamageEvent::CAUSE_MAGIC, $primary));
		ParticleFx::arc($actor, $target, 215, 120, 255, 7 + min(2, $level), "oracle-mesh-main");

		$forkDamage = max(0.2, (float) $this->setting("fork_damage", 0.9)) + (($level - 1) * 0.14);
		$hits = 0;
		foreach($target->getWorld()->getNearbyEntities($target->getBoundingBox()->expandedCopy(max(2.0, (float) $this->setting("fork_radius", 3.0)), 3.0, max(2.0, (float) $this->setting("fork_radius", 3.0))), $target) as $entity){
			if(!$entity instanceof Living || $entity === $target || $entity === $actor){
				continue;
			}
			$entity->attack(new EntityDamageByEntityEvent($actor, $entity, EntityDamageEvent::CAUSE_MAGIC, $forkDamage));
			ParticleFx::arc($target, $entity, 225, 150, 255, 5 + min(2, $level), "oracle-mesh-fork");
			$hits++;
			if($hits >= 2){
				break;
			}
		}

		ParticleFx::pulse($actor, 210, 120, 255, 7 + $level + $hits, 0.90, "oracle-mesh-self", 0.12);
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