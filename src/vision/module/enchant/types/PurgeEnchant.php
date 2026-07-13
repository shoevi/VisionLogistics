<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use function max;
use function min;

final class PurgeEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "purge",
			name: "&5✦ Purge",
			rarity: EnchantRarity::ULTIMATE,
			maxLevel: 5,
			triggers: [EnchantTrigger::ON_HIT],
			baseProcChance: 0.12,
			procChancePerLevel: 0.03,
			cooldownSeconds: 2.2,
			description: "Resonance fracture - devastates damaged targets through adaptive armor penetration scaling.",
			applicableTargets: ["weapon", "sword", "axe"],
			priority: 60,
			settings: [
				"base_bonus_damage" => 0.6,
				"missing_hp_scale" => 0.08,
				"max_bonus_damage" => 5.8,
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

		$missingRatio = 1.0 - min(1.0, max(0.0, $victim->getHealth() / max(1.0, $victim->getMaxHealth())));
		return 0.7 + min(1.1, $missingRatio * 1.6) + (($level - 1) * 0.03);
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

		$missingHealth = max(0.0, $victim->getMaxHealth() - $victim->getHealth());
		$bonus = max(0.0, (float) $this->setting("base_bonus_damage", 0.6));
		$bonus += min((float) $this->setting("max_bonus_damage", 5.8), $missingHealth * max(0.0, (float) $this->setting("missing_hp_scale", 0.08)));
		$bonus += ($level - 1) * 0.28;
		$bonus = min(max(0.0, (float) $this->setting("max_bonus_damage", 5.8)), $bonus);
		$event->setBaseDamage($event->getBaseDamage() + $bonus);
		ParticleFx::pulse($victim, 170, 110, 255, 6 + $level, 0.7 + ($level * 0.05), "purge-fracture");
	}
}
