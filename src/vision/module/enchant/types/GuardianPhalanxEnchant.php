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

final class GuardianPhalanxEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "guardian_phalanx",
			name: "&3✦ Guardian Phalanx",
			rarity: EnchantRarity::COSMIC,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_DAMAGED],
			baseProcChance: 0.13,
			procChancePerLevel: 0.03,
			cooldownSeconds: 4.2,
			description: "Summons spectral guardians that intercept pressure, shave incoming burst, and punish stacked raiders around you.",
			applicableTargets: ["armor", "helmet", "chestplate"],
			priority: 24,
			settings: [
				"damage_reduction" => 0.18,
				"retaliation_damage" => 2.1,
				"splash_radius" => 4.2,
				"max_sentinels" => 2,
			]
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		$actor = $context->actor;
		$pressure = 0;
		foreach($actor->getWorld()->getNearbyEntities($actor->getBoundingBox()->expandedCopy(4.5, 3.0, 4.5), $actor) as $entity){
			if($entity instanceof Living){
				$pressure++;
			}
		}

		$event = $context->getEvent();
		$incomingWeight = $event instanceof EntityDamageByEntityEvent ? min(0.9, $event->getBaseDamage() * 0.05) : 0.0;
		return 0.9 + min(0.95, $pressure * 0.22) + $incomingWeight + (($level - 1) * 0.04);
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

		$reduction = max(0.0, (float) $this->setting("damage_reduction", 0.18)) + (($level - 1) * 0.03);
		$event->setBaseDamage($event->getBaseDamage() * (1.0 - min(0.58, $reduction)));

		$retaliation = max(0.5, (float) $this->setting("retaliation_damage", 2.1)) + (($level - 1) * 0.55);
		$attacker->attack(new EntityDamageByEntityEvent($context->actor, $attacker, EntityDamageEvent::CAUSE_MAGIC, min(5.4, $retaliation)));

		$hits = 0;
		$radius = max(2.0, (float) $this->setting("splash_radius", 4.2));
		$maxSentinels = max(1, (int) $this->setting("max_sentinels", 2)) + min(1, $level - 1);
		foreach($context->actor->getWorld()->getNearbyEntities($attacker->getBoundingBox()->expandedCopy($radius, $radius, $radius), $attacker) as $entity){
			if(!$entity instanceof Living || $entity === $context->actor || $entity === $attacker){
				continue;
			}

			$dx = $entity->getLocation()->x - $context->actor->getLocation()->x;
			$dz = $entity->getLocation()->z - $context->actor->getLocation()->z;
			$distance = sqrt(($dx * $dx) + ($dz * $dz));
			if($distance <= 0.001){
				continue;
			}

			$entity->attack(new EntityDamageByEntityEvent($context->actor, $entity, EntityDamageEvent::CAUSE_MAGIC, 0.9 + ($level * 0.45)));
			$entity->setMotion(new Vector3(($dx / $distance) * 0.26, 0.20, ($dz / $distance) * 0.26));
			ParticleFx::arc($context->actor, $entity, 60, 220, 255, 5 + min(3, $level), "guardian-phalanx-chain");
			$hits++;
			if($hits >= $maxSentinels){
				break;
			}
		}

		ParticleFx::pulse($context->actor, 70, 205, 255, 8 + $hits + $level, 0.92, "guardian-phalanx-core");
		ParticleFx::spiral($context->actor, 90, 240, 255, 2, 18 + ($level * 2), 1.05, 1.2, "guardian-phalanx-spiral", 0.14);
		ParticleFx::burst($context->actor, 120, 255, 255, 10 + $hits, 1.15, "guardian-phalanx-burst", 0.16);
		ParticleFx::arc($context->actor, $attacker, 120, 255, 255, 6 + min(2, $level), "guardian-phalanx-mark");
	}
}