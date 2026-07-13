<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByChildEntityEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use function floor;
use function max;
use function min;

final class ShrapnelVolleyEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "shrapnel_volley",
			name: "&a✦ Shrapnel Volley",
			rarity: EnchantRarity::ULTIMATE,
			maxLevel: 5,
			triggers: [EnchantTrigger::ON_PROJECTILE_HIT],
			baseProcChance: 0.14,
			procChancePerLevel: 0.025,
			cooldownSeconds: 2.3,
			description: "Fragment warhead - projectiles detonate into lethal shard barrages targeting nearby hostiles.",
			applicableTargets: ["bow"],
			priority: 56,
			settings: [
				"radius" => 4.4,
				"shard_damage" => 1.5,
				"max_targets" => 4,
			]
		);
	}

	public function proc(ProcContext $context, int $level, array $runtime = []) : void{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByChildEntityEvent){
			return;
		}
		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return;
		}

		$radius = max(1.8, (float) $this->setting("radius", 4.4));
		$shardDamage = max(0.2, (float) $this->setting("shard_damage", 1.5)) + (($level - 1) * 0.25);
		$maxTargets = max(1, (int) $this->setting("max_targets", 4)) + max(0, (int) floor(($level - 1) / 3));
		$hits = 0;
		foreach($victim->getWorld()->getNearbyEntities($victim->getBoundingBox()->expandedCopy($radius, $radius, $radius), $victim) as $entity){
			if(!$entity instanceof Living || $entity === $victim || $entity === $context->actor){
				continue;
			}
			$entity->attack(new EntityDamageByEntityEvent($context->actor, $entity, EntityDamageEvent::CAUSE_ENTITY_ATTACK, $shardDamage));
			ParticleFx::arc($victim, $entity, 140, 255, 170, 5 + min(3, $level), "shrapnel-volley");
			$hits++;
			if($hits >= $maxTargets){
				break;
			}
		}
		ParticleFx::pulse($victim, 120, 255, 160, 7 + $hits, 0.7 + ($level * 0.04), "shrapnel-burst");
	}
}
