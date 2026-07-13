<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\math\Vector3;
use function max;
use function min;
use function sqrt;

final class GravityWellEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "gravity_well",
			name: "&1✦ Gravity Well",
			rarity: EnchantRarity::COSMIC,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_HIT],
			baseProcChance: 0.10,
			procChancePerLevel: 0.025,
			cooldownSeconds: 3.2,
			description: "Singularity engine - converges nearby combatants inward through gravitational manipulation.",
			applicableTargets: ["weapon", "sword", "axe"],
			priority: 46,
			settings: [
				"radius" => 4.6,
				"pull_strength" => 0.45,
				"max_targets" => 3,
			]
		);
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

		$radius = max(2.0, (float) $this->setting("radius", 4.6));
		$pull = max(0.15, (float) $this->setting("pull_strength", 0.45)) + (($level - 1) * 0.06);
		$maxTargets = max(1, (int) $this->setting("max_targets", 3)) + max(0, $level - 2);
		$hits = 0;
		foreach($victim->getWorld()->getNearbyEntities($victim->getBoundingBox()->expandedCopy($radius, $radius, $radius), $victim) as $entity){
			if(!$entity instanceof Living || $entity === $victim || $entity === $context->actor){
				continue;
			}
			$dx = $victim->getLocation()->x - $entity->getLocation()->x;
			$dz = $victim->getLocation()->z - $entity->getLocation()->z;
			$distance = sqrt(($dx * $dx) + ($dz * $dz));
			if($distance <= 0.001){
				continue;
			}
			$entity->setMotion(new Vector3(($dx / $distance) * $pull, 0.14, ($dz / $distance) * $pull));
			ParticleFx::arc($entity, $victim, 80, 120, 255, 5 + min(3, $level), "gravity-well-arc");
			$hits++;
			if($hits >= $maxTargets){
				break;
			}
		}
		if($hits > 0){
			ParticleFx::pulse($victim, 100, 140, 255, 8 + $hits, 0.75, "gravity-well-core");
		}
	}
}
