<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\math\Vector3;
use function max;
use function min;
use function sqrt;

final class ShadowhookEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "shadowhook",
			name: "&d✦ Shadowhook",
			rarity: EnchantRarity::COSMIC,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_HIT],
			baseProcChance: 0.11,
			procChancePerLevel: 0.03,
			cooldownSeconds: 1.8,
			description: "Spectral hook that snaps the victim into melee range and drags one support target out of position.",
			applicableTargets: ["weapon", "sword"],
			priority: 45,
			settings: [
				"bonus_damage" => 1.0,
				"pull_strength" => 0.48,
				"radius" => 3.8,
				"chain_pull_strength" => 0.30,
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

		$event->setBaseDamage($event->getBaseDamage() + max(0.4, (float) $this->setting("bonus_damage", 1.0)) + (($level - 1) * 0.22));
		$this->pullToward($context->actor, $victim, max(0.12, (float) $this->setting("pull_strength", 0.48)) + (($level - 1) * 0.04), 0.18);
		$direction = $context->actor->getDirectionVector()->normalize()->multiply(0.12 + (($level - 1) * 0.02));
		$context->actor->setMotion(new Vector3($direction->x, max(0.08, $context->actor->getMotion()->y), $direction->z));

		$radius = max(2.0, (float) $this->setting("radius", 3.8));
		foreach($victim->getWorld()->getNearbyEntities($victim->getBoundingBox()->expandedCopy($radius, $radius, $radius), $victim) as $entity){
			if(!$entity instanceof Living || $entity === $victim || $entity === $context->actor){
				continue;
			}
			$this->pullToward($victim, $entity, max(0.08, (float) $this->setting("chain_pull_strength", 0.30)) + (($level - 1) * 0.03), 0.10);
			ParticleFx::arc($entity, $victim, 215, 120, 255, 5 + min(2, $level), "shadowhook-chain");
			break;
		}

		ParticleFx::spiral($context->actor, 200, 110, 255, 1, 14 + ($level * 2), 0.85, 0.9, "shadowhook-spiral", 0.08);
		ParticleFx::arc($victim, $context->actor, 220, 120, 255, 6 + min(2, $level), "shadowhook-main");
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