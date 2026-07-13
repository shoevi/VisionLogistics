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

final class BarricadeDriveEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "barricade_drive",
			name: "&e✦ Barricade Drive",
			rarity: EnchantRarity::COSMIC,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_DAMAGED],
			baseProcChance: 0.12,
			procChancePerLevel: 0.025,
			cooldownSeconds: 4.8,
			description: "Emergency barricade engine that cuts burst, throws raiders off your line, and stabilizes your hold point.",
			applicableTargets: ["armor", "leggings", "boots"],
			priority: 22,
			settings: [
				"damage_reduction" => 0.17,
				"push_strength" => 0.38,
				"radius" => 4.5,
				"burst_damage" => 1.3,
				"heal" => 0.8,
			]
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		$ratio = $context->actor->getHealth() / max(1.0, $context->actor->getMaxHealth());
		return 1.0 + ((1.0 - $ratio) * 0.95) + (($level - 1) * 0.04);
	}

	public function proc(ProcContext $context, int $level, array $runtime = []) : void{
		$event = $context->getEvent();
		if($event instanceof EntityDamageByEntityEvent){
			$event->setBaseDamage($event->getBaseDamage() * (1.0 - min(0.50, max(0.0, (float) $this->setting("damage_reduction", 0.17)) + (($level - 1) * 0.025))));
		}

		$actor = $context->actor;
		$radius = max(2.0, (float) $this->setting("radius", 4.5));
		$push = max(0.12, (float) $this->setting("push_strength", 0.38)) + (($level - 1) * 0.03);
		$damage = max(0.2, (float) $this->setting("burst_damage", 1.3)) + (($level - 1) * 0.10);
		$hits = 0;
		foreach($actor->getWorld()->getNearbyEntities($actor->getBoundingBox()->expandedCopy($radius, $radius, $radius), $actor) as $entity){
			if(!$entity instanceof Living){
				continue;
			}
			$this->pushFrom($actor, $entity, $push, 0.24);
			$entity->attack(new EntityDamageByEntityEvent($actor, $entity, EntityDamageEvent::CAUSE_MAGIC, $damage));
			$hits++;
			if($hits >= 3){
				break;
			}
		}
		if($hits > 0){
			$actor->setHealth(min($actor->getMaxHealth(), $actor->getHealth() + min(1.9, max(0.0, (float) $this->setting("heal", 0.8)) + (($level - 1) * 0.10))));
		}
		ParticleFx::burst($actor, 255, 200, 90, 12 + min(4, $hits), 1.25, "barricade-drive-burst", 0.10);
		ParticleFx::infernoRing($actor, 10 + $level, 1.15, "barricade-drive-ring", 0.10);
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