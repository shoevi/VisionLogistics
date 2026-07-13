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

final class DeadzoneEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "deadzone",
			name: "&4✦ Deadzone",
			rarity: EnchantRarity::LEGENDARY,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_PROJECTILE_HIT],
			baseProcChance: 0.12,
			procChancePerLevel: 0.03,
			cooldownSeconds: 2.8,
			description: "Explosive impact matrix - projectiles detonate into a devastation field that damages nearby combatants.",
			applicableTargets: ["bow"],
			priority: 57,
			settings: [
				"radius" => 3.8,
				"splash_scale" => 0.42,
				"max_targets" => 3,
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

		$radius = max(1.5, (float) $this->setting("radius", 3.8));
		$damage = max(0.0, $event->getBaseDamage()) * min(0.9, max(0.1, (float) $this->setting("splash_scale", 0.42)));
		$damage += ($level - 1) * 0.22;
		$maxTargets = max(1, (int) $this->setting("max_targets", 3)) + max(0, (int) floor(($level - 1) / 2));
		$hits = 0;
		foreach($victim->getWorld()->getNearbyEntities($victim->getBoundingBox()->expandedCopy($radius, $radius, $radius), $victim) as $entity){
			if(!$entity instanceof Living || $entity === $victim || $entity === $context->actor){
				continue;
			}
			$entity->attack(new EntityDamageByEntityEvent($context->actor, $entity, EntityDamageEvent::CAUSE_ENTITY_ATTACK, $damage));
			ParticleFx::arc($victim, $entity, 255, 70, 90, 5 + min(2, $level), "deadzone-link");
			$hits++;
			if($hits >= $maxTargets){
				break;
			}
		}
		ParticleFx::pulse($victim, 255, 60, 80, 7 + $hits, 0.72 + ($level * 0.05), "deadzone-core");
	}
}
