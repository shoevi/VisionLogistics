<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use function max;
use function min;

final class DuelistTempoEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "duelist_tempo",
			name: "&3✦ Duelist Tempo",
			rarity: EnchantRarity::LEGENDARY,
			maxLevel: 5,
			triggers: [EnchantTrigger::ON_HIT],
			baseProcChance: 0.12,
			procChancePerLevel: 0.03,
			cooldownSeconds: 1.6,
			description: "Precision timing matrix - amplifies singular-combat superiority with escalating burst potential.",
			applicableTargets: ["sword"],
			priority: 53,
			settings: [
				"scan_radius" => 6.0,
				"solo_bonus_damage" => 2.2,
				"crowd_penalty_scale" => 0.55,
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
			return 0.55;
		}

		$radius = max(2.0, (float) $this->setting("scan_radius", 6.0));
		$nearby = 0;
		foreach($context->actor->getWorld()->getNearbyEntities($context->actor->getBoundingBox()->expandedCopy($radius, $radius, $radius), $context->actor) as $entity){
			if($entity instanceof Living){
				$nearby++;
			}
		}
		$pressure = min(3, $nearby);
		return 1.1 - ($pressure * 0.2) + (($level - 1) * 0.03);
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

		$radius = max(2.0, (float) $this->setting("scan_radius", 6.0));
		$nearby = 0;
		foreach($context->actor->getWorld()->getNearbyEntities($context->actor->getBoundingBox()->expandedCopy($radius, $radius, $radius), $context->actor) as $entity){
			if($entity instanceof Living){
				$nearby++;
			}
		}
		$soloBonus = max(0.0, (float) $this->setting("solo_bonus_damage", 2.2)) + (($level - 1) * 0.3);
		$scale = max(0.15, min(1.0, (float) $this->setting("crowd_penalty_scale", 0.55) + (($nearby <= 1 ? 0 : -0.08 * ($nearby - 1)))));
		$event->setBaseDamage($event->getBaseDamage() + ($soloBonus * $scale));
		ParticleFx::pulse($context->actor, 70, 210, 255, 6 + min(4, $level), 0.72, "duelist-tempo");
	}
}
