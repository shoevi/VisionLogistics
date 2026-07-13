<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\math\Vector3;
use function abs;
use function max;
use function min;
use function sqrt;

final class SiegecleaverEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "siegecleaver",
			name: "&7✦ Siegecleaver",
			rarity: EnchantRarity::COSMIC,
			maxLevel: 5,
			triggers: [EnchantTrigger::ON_HIT],
			baseProcChance: 0.13,
			procChancePerLevel: 0.03,
			cooldownSeconds: 1.25,
			description: "Breach axe pattern that shears clustered defenders sideways and tears a lane through stacks.",
			applicableTargets: ["weapon", "axe"],
			priority: 51,
			settings: [
				"bonus_damage" => 1.5,
				"radius" => 4.2,
				"splash_damage" => 1.8,
				"shear_strength" => 0.38,
			]
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent || !$event->getEntity() instanceof Living){
			return 0.5;
		}
		$victim = $event->getEntity();
		$nearby = 0;
		foreach($victim->getWorld()->getNearbyEntities($victim->getBoundingBox()->expandedCopy(4.2, 3.0, 4.2), $victim) as $entity){
			if($entity instanceof Living && $entity !== $context->actor){
				$nearby++;
			}
		}
		return 0.95 + min(0.95, $nearby * 0.18) + (($level - 1) * 0.04);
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

		$event->setBaseDamage($event->getBaseDamage() + max(0.5, (float) $this->setting("bonus_damage", 1.5)) + (($level - 1) * 0.28));
		$radius = max(2.0, (float) $this->setting("radius", 4.2));
		$splash = max(0.2, (float) $this->setting("splash_damage", 1.8)) + (($level - 1) * 0.18);
		$shear = max(0.10, (float) $this->setting("shear_strength", 0.38)) + (($level - 1) * 0.03);
		$hits = 0;
		foreach($victim->getWorld()->getNearbyEntities($victim->getBoundingBox()->expandedCopy($radius, $radius, $radius), $victim) as $entity){
			if(!$entity instanceof Living || $entity === $victim || $entity === $context->actor){
				continue;
			}
			$entity->attack(new EntityDamageByEntityEvent($context->actor, $entity, EntityDamageEvent::CAUSE_ENTITY_ATTACK, $splash));
			$this->shearRelativeTo($context->actor, $victim, $entity, $shear);
			ParticleFx::arc($victim, $entity, 180, 180, 180, 5 + min(2, $level), "siegecleaver-shear");
			$hits++;
			if($hits >= 3){
				break;
			}
		}
		ParticleFx::burst($victim, 210, 210, 210, 10 + $hits, 1.15, "siegecleaver-burst", 0.08);
	}

	private function shearRelativeTo(Living $actor, Living $victim, Living $target, float $strength) : void{
		$baseX = $victim->getLocation()->x - $actor->getLocation()->x;
		$baseZ = $victim->getLocation()->z - $actor->getLocation()->z;
		$distance = sqrt(($baseX * $baseX) + ($baseZ * $baseZ));
		if($distance <= 0.001){
			return;
		}
		$normX = $baseX / $distance;
		$normZ = $baseZ / $distance;
		$sideX = -$normZ;
		$sideZ = $normX;
		$targetSide = (($target->getLocation()->x - $victim->getLocation()->x) * $sideX) + (($target->getLocation()->z - $victim->getLocation()->z) * $sideZ);
		$sign = $targetSide >= 0.0 ? 1.0 : -1.0;
		$target->setMotion(new Vector3($sideX * $strength * $sign, 0.18 + (abs($targetSide) * 0.01), $sideZ * $strength * $sign));
	}
}