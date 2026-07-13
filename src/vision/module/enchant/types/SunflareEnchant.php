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

final class SunflareEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "sunflare",
			name: "&6✦ Sunflare",
			rarity: EnchantRarity::ULTIMATE,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_HIT],
			baseProcChance: 0.12,
			procChancePerLevel: 0.03,
			cooldownSeconds: 1.6,
			description: "Solar detonation that launches the focus target skyward and scorches enemies clustered around them.",
			applicableTargets: ["weapon", "sword"],
			priority: 46,
			settings: [
				"bonus_damage" => 1.5,
				"lift" => 0.34,
				"radius" => 3.8,
				"splash_damage" => 1.2,
				"push_strength" => 0.26,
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

		$event->setBaseDamage($event->getBaseDamage() + max(0.5, (float) $this->setting("bonus_damage", 1.5)) + (($level - 1) * 0.24));
		$victim->setMotion(new Vector3(0.0, max(0.18, (float) $this->setting("lift", 0.34)) + (($level - 1) * 0.03), 0.0));

		$radius = max(2.0, (float) $this->setting("radius", 3.8));
		$damage = max(0.2, (float) $this->setting("splash_damage", 1.2)) + (($level - 1) * 0.16);
		$push = max(0.08, (float) $this->setting("push_strength", 0.26)) + (($level - 1) * 0.03);
		$hits = 0;
		foreach($victim->getWorld()->getNearbyEntities($victim->getBoundingBox()->expandedCopy($radius, $radius, $radius), $victim) as $entity){
			if(!$entity instanceof Living || $entity === $victim || $entity === $context->actor){
				continue;
			}
			$entity->attack(new EntityDamageByEntityEvent($context->actor, $entity, EntityDamageEvent::CAUSE_MAGIC, $damage));
			$this->pushFrom($victim, $entity, $push, 0.24);
			ParticleFx::arc($victim, $entity, 255, 190, 90, 5 + min(2, $level), "sunflare-chain");
			$hits++;
			if($hits >= 2 + min(1, $level - 1)){
				break;
			}
		}

		ParticleFx::burst($victim, 255, 190, 85, 12 + $hits, 1.2, "sunflare-burst", 0.08);
		ParticleFx::infernoRing($victim, 11 + $level, 1.15, "sunflare-ring", 0.08);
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