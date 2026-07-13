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

final class LeviathanWardEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "leviathan_ward",
			name: "&1✦ Leviathan Ward",
			rarity: EnchantRarity::COSMIC,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_DAMAGED],
			baseProcChance: 0.12,
			procChancePerLevel: 0.03,
			cooldownSeconds: 4.6,
			description: "Calls up abyssal wardens that crush the lead attacker and drag backup raiders off your box line.",
			applicableTargets: ["armor", "boots", "chestplate"],
			priority: 25,
			settings: [
				"damage_reduction" => 0.14,
				"drag_strength" => 0.34,
				"radius" => 4.6,
				"max_targets" => 2,
			]
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent){
			return 0.4;
		}

		$actor = $context->actor;
		$healthRatio = $actor->getHealth() / max(1.0, $actor->getMaxHealth());
		return 0.9 + ((1.0 - $healthRatio) * 0.9) + min(0.8, $event->getBaseDamage() * 0.05) + (($level - 1) * 0.04);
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

		$reduction = max(0.0, (float) $this->setting("damage_reduction", 0.14)) + (($level - 1) * 0.03);
		$event->setBaseDamage($event->getBaseDamage() * (1.0 - min(0.48, $reduction)));

		$actor = $context->actor;
		$radius = max(2.0, (float) $this->setting("radius", 4.6));
		$drag = max(0.10, (float) $this->setting("drag_strength", 0.34)) + (($level - 1) * 0.04);
		$maxTargets = max(1, (int) $this->setting("max_targets", 2)) + min(1, $level - 1);

		$hits = 0;
		foreach($actor->getWorld()->getNearbyEntities($actor->getBoundingBox()->expandedCopy($radius, $radius, $radius), $actor) as $entity){
			if(!$entity instanceof Living || $entity === $attacker){
				continue;
			}

			$dx = $actor->getLocation()->x - $entity->getLocation()->x;
			$dz = $actor->getLocation()->z - $entity->getLocation()->z;
			$distance = sqrt(($dx * $dx) + ($dz * $dz));
			if($distance <= 0.001 || $distance > $radius){
				continue;
			}

			$entity->setMotion(new Vector3(($dx / $distance) * $drag, 0.10, ($dz / $distance) * $drag));
			$entity->attack(new EntityDamageByEntityEvent($actor, $entity, EntityDamageEvent::CAUSE_MAGIC, 0.7 + ($level * 0.35)));
			ParticleFx::arc($actor, $entity, 40, 120, 255, 5 + min(2, $level), "leviathan-ward-chain");
			$hits++;
			if($hits >= $maxTargets){
				break;
			}
		}

		$attacker->attack(new EntityDamageByEntityEvent($actor, $attacker, EntityDamageEvent::CAUSE_MAGIC, 1.6 + ($level * 0.5)));
		ParticleFx::pulse($actor, 35, 115, 255, 8 + $hits + $level, 0.94, "leviathan-ward-core");
		ParticleFx::spiral($actor, 50, 140, 255, 2, 18 + ($level * 2), 1.10, 1.25, "leviathan-ward-spiral", 0.16);
		ParticleFx::burst($actor, 60, 160, 255, 10 + $hits, 1.20, "leviathan-ward-burst", 0.16);
		ParticleFx::arc($actor, $attacker, 70, 170, 255, 6 + min(2, $level), "leviathan-ward-anchor");
	}
}