<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\math\Vector3;
use function max;
use function min;
use function sqrt;

final class BastionSentinelEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "bastion_sentinel",
			name: "&b✦ Bastion Sentinel",
			rarity: EnchantRarity::LEGENDARY,
			maxLevel: 5,
			triggers: [EnchantTrigger::ON_ARMOR_TICK],
			baseProcChance: 1.0,
			procChancePerLevel: 0.0,
			cooldownSeconds: 2.8,
			description: "Spectral sentries orbit your position and zap raiders who linger too close to your defensive line.",
			applicableTargets: ["armor", "helmet", "chestplate"],
			priority: 19,
			settings: [
				"radius" => 4.8,
				"damage" => 1.0,
				"max_targets" => 2,
				"knockback" => 0.22,
			]
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		$actor = $context->actor;
		$targets = 0;
		foreach($actor->getWorld()->getNearbyEntities($actor->getBoundingBox()->expandedCopy(5.2, 3.0, 5.2), $actor) as $entity){
			if($entity instanceof Living){
				$targets++;
			}
		}

		if($targets === 0){
			return 0.0;
		}

		return 0.95 + min(1.0, $targets * 0.18) + (($level - 1) * 0.04);
	}

	public function proc(ProcContext $context, int $level, array $runtime = []) : void{
		$actor = $context->actor;
		$radius = max(2.5, (float) $this->setting("radius", 4.8));
		$damage = max(0.3, (float) $this->setting("damage", 1.0)) + (($level - 1) * 0.35);
		$knockback = max(0.08, (float) $this->setting("knockback", 0.22)) + (($level - 1) * 0.02);
		$maxTargets = max(1, (int) $this->setting("max_targets", 2)) + intdiv(max(0, $level - 1), 2);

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

			$entity->attack(new EntityDamageByEntityEvent($actor, $entity, EntityDamageEvent::CAUSE_MAGIC, min(3.4, $damage)));
			$entity->setMotion(new Vector3(($dx / $distance) * $knockback, 0.16, ($dz / $distance) * $knockback));
			ParticleFx::arc($actor, $entity, 90, 240, 255, 5 + min(3, $level), "bastion-sentinel-zap");
			$hits++;
			if($hits >= $maxTargets){
				break;
			}
		}

		if($hits > 0){
			ParticleFx::pulse($actor, 80, 230, 255, 7 + $hits, 0.90, "bastion-sentinel-core", 0.20);
			ParticleFx::burst($actor, 100, 245, 255, 8 + $hits, 1.05, "bastion-sentinel-burst", 0.20, false);
			ParticleFx::spiral($actor, 70, 220, 255, 1, 14 + $hits, 0.95, 0.9, "bastion-sentinel-spiral", 0.20);
		}
	}
}