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

final class MonolithWardEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "monolith_ward",
			name: "&3✦ Monolith Ward",
			rarity: EnchantRarity::COSMIC,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_ARMOR_TICK],
			baseProcChance: 1.0,
			procChancePerLevel: 0.0,
			cooldownSeconds: 3.4,
			description: "Wardstone pulse that siphons nearby raiders and hardens your stance when the box gets crowded.",
			applicableTargets: ["armor", "chestplate", "helmet"],
			priority: 20,
			settings: [
				"radius" => 4.8,
				"damage" => 1.0,
				"heal" => 0.8,
				"pull_strength" => 0.18,
			]
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		$nearby = 0;
		foreach($context->actor->getWorld()->getNearbyEntities($context->actor->getBoundingBox()->expandedCopy(4.8, 3.0, 4.8), $context->actor) as $entity){
			if($entity instanceof Living){
				$nearby++;
			}
		}
		return $nearby === 0 ? 0.0 : 0.95 + min(0.95, $nearby * 0.18) + (($level - 1) * 0.04);
	}

	public function proc(ProcContext $context, int $level, array $runtime = []) : void{
		$actor = $context->actor;
		$radius = max(2.0, (float) $this->setting("radius", 4.8));
		$damage = max(0.2, (float) $this->setting("damage", 1.0)) + (($level - 1) * 0.16);
		$heal = max(0.0, (float) $this->setting("heal", 0.8)) + (($level - 1) * 0.12);
		$pull = max(0.06, (float) $this->setting("pull_strength", 0.18)) + (($level - 1) * 0.02);
		$hits = 0;
		foreach($actor->getWorld()->getNearbyEntities($actor->getBoundingBox()->expandedCopy($radius, $radius, $radius), $actor) as $entity){
			if(!$entity instanceof Living){
				continue;
			}
			$entity->attack(new EntityDamageByEntityEvent($actor, $entity, EntityDamageEvent::CAUSE_MAGIC, $damage));
			$this->pullToward($actor, $entity, $pull, 0.10);
			ParticleFx::arc($entity, $actor, 80, 220, 255, 5 + min(2, $level), "monolith-ward-drain");
			$hits++;
			if($hits >= 2){
				break;
			}
		}
		if($hits > 0){
			$actor->setHealth(min($actor->getMaxHealth(), $actor->getHealth() + min(3.0, $heal + ($hits * 0.12))));
		}
		ParticleFx::pulse($actor, 90, 225, 255, 8 + $hits + $level, 0.95, "monolith-ward-self", 0.14);
		ParticleFx::spiral($actor, 90, 220, 255, 2, 15 + ($level * 2), 1.0, 1.0, "monolith-ward-spiral", 0.14);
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