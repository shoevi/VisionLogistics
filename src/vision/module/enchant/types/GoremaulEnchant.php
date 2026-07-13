<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\math\Vector3;
use function max;
use function sqrt;

final class GoremaulEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "goremaul",
			name: "&4✦ Goremaul",
			rarity: EnchantRarity::ULTIMATE,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_HIT],
			baseProcChance: 0.12,
			procChancePerLevel: 0.03,
			cooldownSeconds: 1.7,
			description: "Butcher's hook that drags the target into kill range and ruptures anyone stacked behind them.",
			applicableTargets: ["weapon", "axe"],
			priority: 45,
			settings: [
				"bonus_damage" => 1.3,
				"pull_strength" => 0.52,
				"rupture_damage" => 1.1,
				"radius" => 3.8,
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

		$event->setBaseDamage($event->getBaseDamage() + max(0.5, (float) $this->setting("bonus_damage", 1.3)) + (($level - 1) * 0.26));
		$this->pullToward($context->actor, $victim, max(0.12, (float) $this->setting("pull_strength", 0.52)) + (($level - 1) * 0.04), 0.12);
		$victim->setMotion(new Vector3($victim->getMotion()->x, 0.10, $victim->getMotion()->z));

		$rupture = max(0.2, (float) $this->setting("rupture_damage", 1.1)) + (($level - 1) * 0.16);
		$radius = max(2.0, (float) $this->setting("radius", 3.8));
		$hits = 0;
		foreach($victim->getWorld()->getNearbyEntities($victim->getBoundingBox()->expandedCopy($radius, $radius, $radius), $victim) as $entity){
			if(!$entity instanceof Living || $entity === $victim || $entity === $context->actor){
				continue;
			}
			$entity->attack(new EntityDamageByEntityEvent($context->actor, $entity, EntityDamageEvent::CAUSE_MAGIC, $rupture));
			$this->pullToward($victim, $entity, 0.20 + (($level - 1) * 0.02), 0.08);
			ParticleFx::arc($entity, $victim, 255, 90, 90, 5 + min(2, $level), "goremaul-rupture");
			$hits++;
			if($hits >= 2){
				break;
			}
		}
		ParticleFx::burst($victim, 255, 75, 80, 11 + $hits, 1.05, "goremaul-burst", 0.08);
	}

	private function pullToward(Living $origin, Living $target, float $strength, float $y) : void{
		$dx = $origin->getLocation()->x - $target->getLocation()->x;
		$dz = $origin->getLocation()->z - $target->getLocation()->z;
		$distance = sqrt(($dx * $dx) + ($dz * $dz));
		if($distance <= 0.001){
			return;
		}
		$target->setMotion(new Vector3(($dx / $distance) * $strength, $y, ($dz / $distance) * $strength));
	}
}