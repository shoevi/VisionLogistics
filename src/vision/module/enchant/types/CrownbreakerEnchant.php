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

final class CrownbreakerEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "crownbreaker",
			name: "&6✦ Crownbreaker",
			rarity: EnchantRarity::COSMIC,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_HIT],
			baseProcChance: 0.12,
			procChancePerLevel: 0.03,
			cooldownSeconds: 1.6,
			description: "Royal verdict burst that detonates around wounded targets and breaks the formation supporting them.",
			applicableTargets: ["weapon", "sword"],
			priority: 54,
			settings: [
				"threshold" => 0.62,
				"bonus_damage" => 1.6,
				"verdict_damage" => 1.4,
				"radius" => 4.0,
				"max_targets" => 2,
				"push_strength" => 0.30,
			]
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent || !$event->getEntity() instanceof Living){
			return 0.45;
		}
		$victim = $event->getEntity();
		$ratio = $victim->getHealth() / max(1.0, $victim->getMaxHealth());
		return 0.9 + ((1.0 - $ratio) * 1.2) + (($level - 1) * 0.05);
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

		$ratio = $victim->getHealth() / max(1.0, $victim->getMaxHealth());
		$bonus = max(0.5, (float) $this->setting("bonus_damage", 1.6)) + (($level - 1) * 0.34);
		if($ratio <= max(0.10, min(0.95, (float) $this->setting("threshold", 0.62)))){
			$bonus += (1.0 - $ratio) * 2.2;
		}
		$event->setBaseDamage($event->getBaseDamage() + min(5.5, $bonus));

		$victim->setMotion(new Vector3(0.0, 0.21 + (($level - 1) * 0.02), 0.0));
		$radius = max(2.0, (float) $this->setting("radius", 4.0));
		$verdictDamage = max(0.2, (float) $this->setting("verdict_damage", 1.4)) + (($level - 1) * 0.12);
		$push = max(0.08, (float) $this->setting("push_strength", 0.30)) + (($level - 1) * 0.02);
		$hits = 0;
		foreach($victim->getWorld()->getNearbyEntities($victim->getBoundingBox()->expandedCopy($radius, $radius, $radius), $victim) as $entity){
			if(!$entity instanceof Living || $entity === $victim || $entity === $context->actor){
				continue;
			}
			$entity->attack(new EntityDamageByEntityEvent($context->actor, $entity, EntityDamageEvent::CAUSE_MAGIC, $verdictDamage));
			$this->pushFrom($victim, $entity, $push, 0.18);
			ParticleFx::arc($victim, $entity, 255, 220, 120, 6 + min(2, $level), "crownbreaker-chain");
			$hits++;
			if($hits >= max(1, (int) $this->setting("max_targets", 2))){
				break;
			}
		}

		ParticleFx::burst($victim, 255, 220, 110, 12 + $hits, 1.15, "crownbreaker-burst", 0.08);
		ParticleFx::infernoRing($victim, 10 + $level, 1.10, "crownbreaker-ring", 0.08);
	}

	private function pushFrom(Living $origin, Living $target, float $strength, float $y) : void{
		$dx = $target->getLocation()->x - $origin->getLocation()->x;
		$dz = $target->getLocation()->z - $origin->getLocation()->z;
		$distance = sqrt(($dx * $dx) + ($dz * $dz));
		if($distance <= 0.001){
			return;
		}
		$target->setMotion(new Vector3(($dx / $distance) * $strength, $y, ($dz / $distance) * $strength));
	}
}