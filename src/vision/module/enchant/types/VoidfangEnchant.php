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

final class VoidfangEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "voidfang",
			name: "&5✦ Voidfang",
			rarity: EnchantRarity::LEGENDARY,
			maxLevel: 5,
			triggers: [EnchantTrigger::ON_HIT],
			baseProcChance: 0.12,
			procChancePerLevel: 0.025,
			cooldownSeconds: 1.4,
			description: "Abyssal bite that marks weakened prey, drags them inward, and siphons nearby pressure into sustain.",
			applicableTargets: ["weapon", "sword"],
			priority: 52,
			settings: [
				"threshold" => 0.55,
				"base_bonus" => 1.4,
				"execute_bonus" => 2.3,
				"pull_strength" => 0.44,
				"drain_radius" => 3.6,
				"drain_damage" => 1.2,
				"heal" => 0.8,
			]
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent || !$event->getEntity() instanceof Living){
			return 0.45;
		}
		$victim = $event->getEntity();
		$ratio = $victim->getHealth() / max(1.0, $victim->getMaxHealth());
		return 0.9 + ((1.0 - $ratio) * 1.15) + (($level - 1) * 0.05);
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

		$ratio = $victim->getHealth() / max(1.0, $victim->getMaxHealth());
		$bonus = max(0.4, (float) $this->setting("base_bonus", 1.4)) + (($level - 1) * 0.30);
		if($ratio <= max(0.10, min(0.95, (float) $this->setting("threshold", 0.55)))){
			$bonus += max(0.0, (float) $this->setting("execute_bonus", 2.3)) * (1.0 - $ratio);
		}
		$event->setBaseDamage($event->getBaseDamage() + min(5.1, $bonus));

		$this->pullToward($context->actor, $victim, max(0.12, (float) $this->setting("pull_strength", 0.44)) + (($level - 1) * 0.02), 0.14);

		$healed = 0.0;
		$radius = max(2.0, (float) $this->setting("drain_radius", 3.6));
		$drainDamage = max(0.2, (float) $this->setting("drain_damage", 1.2)) + (($level - 1) * 0.14);
		$hits = 0;
		foreach($victim->getWorld()->getNearbyEntities($victim->getBoundingBox()->expandedCopy($radius, $radius, $radius), $victim) as $entity){
			if(!$entity instanceof Living || $entity === $context->actor || $entity === $victim){
				continue;
			}
			$entity->attack(new EntityDamageByEntityEvent($context->actor, $entity, EntityDamageEvent::CAUSE_MAGIC, $drainDamage));
			$this->pullToward($victim, $entity, 0.16 + (($level - 1) * 0.02), 0.08);
			ParticleFx::arc($entity, $context->actor, 180, 90, 255, 5 + min(2, $level), "voidfang-drain");
			$healed += 0.22;
			$hits++;
			if($hits >= 1){
				break;
			}
		}

		$context->actor->setHealth(min($context->actor->getMaxHealth(), $context->actor->getHealth() + min(2.0, max(0.0, (float) $this->setting("heal", 0.8)) + (($level - 1) * 0.08) + $healed)));
		ParticleFx::burst($victim, 175, 80, 255, 10 + $hits + $level, 1.0, "voidfang-burst", 0.08, false);
		ParticleFx::spiral($context->actor, 165, 90, 255, 2, 16 + ($level * 2), 0.95, 1.0, "voidfang-spiral", 0.08);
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