<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use function max;
use function min;

final class ChainbreakerEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "chainbreaker",
			name: "&e✦ Chainbreaker",
			rarity: EnchantRarity::LEGENDARY,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_HIT],
			baseProcChance: 0.11,
			procChancePerLevel: 0.025,
			cooldownSeconds: 4.5,
			description: "Arcane chain reaction - transfers strike force through nearby enemies in cascading arcs of devastation.",
			applicableTargets: ["weapon", "sword", "axe"],
			priority: 70,
			settings: [
				"radius" => 4.2,
				"damage_scale" => 0.35,
				"max_targets" => 2,
			]
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent){
			return 0.5;
		}
		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return 0.5;
		}

		$radius = max(1.0, (float) $this->setting("radius", 4.2));
		$nearby = 0;
		foreach($victim->getWorld()->getNearbyEntities($victim->getBoundingBox()->expandedCopy($radius, $radius, $radius), $victim) as $entity){
			if($entity instanceof Living && $entity !== $context->actor){
				$nearby++;
			}
		}

		return 0.75 + min(1.4, $nearby * 0.23) + (($level - 1) * 0.04);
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

		$radius = max(1.0, (float) $this->setting("radius", 4.2));
		$damageScale = min(1.0, max(0.0, (float) $this->setting("damage_scale", 0.35)));
		$maxTargets = max(1, (int) $this->setting("max_targets", 2)) + max(0, $level - 1);
		$damage = $event->getBaseDamage() * $damageScale;
		if($damage <= 0){
			return;
		}

		$hits = 0;
		foreach($victim->getWorld()->getNearbyEntities($victim->getBoundingBox()->expandedCopy($radius, $radius, $radius), $victim) as $entity){
			if(!$entity instanceof Living || $entity === $victim || $entity === $context->actor){
				continue;
			}
			$entity->attack(new EntityDamageByEntityEvent($context->actor, $entity, EntityDamageEvent::CAUSE_ENTITY_ATTACK, $damage));
			ParticleFx::arc($victim, $entity, 255, 210, 80, 5 + min(3, $level), "chainbreaker-arc");
			$hits++;
			if($hits >= $maxTargets){
				break;
			}
		}
		if($hits > 0){
			ParticleFx::pulse($victim, 255, 235, 120, 6 + $hits, 0.6 + ($hits * 0.08), "chainbreaker-burst");
		}
	}
}
