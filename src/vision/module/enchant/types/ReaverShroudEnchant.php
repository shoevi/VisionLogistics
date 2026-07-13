<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use function max;
use function min;

final class ReaverShroudEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "reaver_shroud",
			name: "&5✦ Reaver Shroud",
			rarity: EnchantRarity::LEGENDARY,
			maxLevel: 5,
			triggers: [EnchantTrigger::ON_DAMAGED],
			baseProcChance: 0.13,
			procChancePerLevel: 0.03,
			cooldownSeconds: 3.6,
			description: "Predatory veil that drains attackers directly and turns nearby collapse pressure into emergency sustain.",
			applicableTargets: ["armor", "leggings"],
			priority: 24,
			settings: [
				"damage_reduction" => 0.12,
				"drain_damage" => 1.2,
				"heal" => 0.9,
				"radius" => 4.6,
			]
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		$ratio = $context->actor->getHealth() / max(1.0, $context->actor->getMaxHealth());
		return 0.95 + ((1.0 - $ratio) * 0.95) + (($level - 1) * 0.04);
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

		$event->setBaseDamage($event->getBaseDamage() * (1.0 - min(0.36, max(0.0, (float) $this->setting("damage_reduction", 0.12)) + (($level - 1) * 0.015))));
		$drain = max(0.2, (float) $this->setting("drain_damage", 1.2)) + (($level - 1) * 0.11);
		$heal = max(0.0, (float) $this->setting("heal", 0.9)) + (($level - 1) * 0.08);
		$hits = 0;
		$attacker->attack(new EntityDamageByEntityEvent($context->actor, $attacker, EntityDamageEvent::CAUSE_MAGIC, $drain));
		ParticleFx::arc($attacker, $context->actor, 255, 95, 170, 6 + min(2, $level), "reaver-shroud-main");
		$hits++;

		$radius = max(2.0, (float) $this->setting("radius", 4.6));
		foreach($context->actor->getWorld()->getNearbyEntities($context->actor->getBoundingBox()->expandedCopy($radius, $radius, $radius), $context->actor) as $entity){
			if(!$entity instanceof Living || $entity === $attacker){
				continue;
			}
			$entity->attack(new EntityDamageByEntityEvent($context->actor, $entity, EntityDamageEvent::CAUSE_MAGIC, $drain * 0.85));
			ParticleFx::arc($entity, $context->actor, 255, 110, 180, 5 + min(2, $level), "reaver-shroud-drain");
			$hits++;
			if($hits >= 2){
				break;
			}
		}

		$context->actor->setHealth(min($context->actor->getMaxHealth(), $context->actor->getHealth() + min(2.1, $heal + ($hits * 0.12))));
		ParticleFx::spiral($context->actor, 255, 105, 170, 2, 16 + ($level * 2), 1.0, 1.1, "reaver-shroud-spiral", 0.12);
	}
}