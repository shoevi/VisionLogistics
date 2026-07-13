<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use function max;
use function min;

final class BacklashCoreEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "backlash_core",
			name: "&c✦ Backlash Core",
			rarity: EnchantRarity::ULTIMATE,
			maxLevel: 5,
			triggers: [EnchantTrigger::ON_DAMAGED],
			baseProcChance: 0.11,
			procChancePerLevel: 0.03,
			cooldownSeconds: 2.4,
			description: "Dimensional reflection matrix - counters incoming burst damage by redistributing kinetic force back through the attacker's axis.",
			applicableTargets: ["armor", "chestplate"],
			priority: 34,
			settings: [
				"reflect_scale" => 0.34,
				"max_reflect_damage" => 5.5,
				"self_reduction" => 0.12,
			]
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent){
			return 0.45;
		}
		return 0.8 + min(1.1, $event->getBaseDamage() * 0.09) + (($level - 1) * 0.04);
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

		$incoming = max(0.0, $event->getBaseDamage());
		$reflect = $incoming * max(0.0, (float) $this->setting("reflect_scale", 0.34));
		$reflect += ($level - 1) * 0.25;
		$reflect = min(max(0.5, (float) $this->setting("max_reflect_damage", 5.5)), $reflect);
		$attacker->attack(new EntityDamageByEntityEvent($context->actor, $attacker, EntityDamageEvent::CAUSE_ENTITY_ATTACK, $reflect));

		$selfReduction = min(0.45, max(0.0, (float) $this->setting("self_reduction", 0.12)) + (($level - 1) * 0.02));
		$event->setBaseDamage($incoming * (1.0 - $selfReduction));
		ParticleFx::arc($context->actor, $attacker, 255, 110, 90, 5 + min(3, $level), "backlash-core");
	}
}
