<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\math\Vector3;
use function max;
use function min;
use function sqrt;

final class IronMaelstromEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "iron_maelstrom",
			name: "&7✦ Iron Maelstrom",
			rarity: EnchantRarity::ULTIMATE,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_ARMOR_TICK],
			baseProcChance: 1.0,
			procChancePerLevel: 0.0,
			cooldownSeconds: 2.6,
			description: "Reactive armor lattice - emits cascading shockwaves to disengage pressure in melee exchanges.",
			applicableTargets: ["armor", "chestplate"],
			priority: 18,
			settings: [
				"radius" => 4.0,
				"push_strength" => 0.24,
				"heal" => 0.5,
			]
		);
	}

	public function proc(ProcContext $context, int $level, array $runtime = []) : void{
		$actor = $context->actor;
		$radius = max(2.0, (float) $this->setting("radius", 4.0));
		$push = max(0.06, (float) $this->setting("push_strength", 0.24)) + (($level - 1) * 0.03);
		$hits = 0;
		foreach($actor->getWorld()->getNearbyEntities($actor->getBoundingBox()->expandedCopy($radius, $radius, $radius), $actor) as $entity){
			if(!$entity instanceof Living){
				continue;
			}
			$dx = $entity->getLocation()->x - $actor->getLocation()->x;
			$dz = $entity->getLocation()->z - $actor->getLocation()->z;
			$distance = sqrt(($dx * $dx) + ($dz * $dz));
			if($distance <= 0.001){
				continue;
			}
			$entity->setMotion(new Vector3(($dx / $distance) * $push, 0.12, ($dz / $distance) * $push));
			$hits++;
		}
		if($hits > 0){
			$heal = max(0.1, (float) $this->setting("heal", 0.5)) + (($level - 1) * 0.1);
			$actor->setHealth(min($actor->getMaxHealth(), $actor->getHealth() + min(2.2, $heal)));
		}
		ParticleFx::pulse($actor, 180, 180, 180, 7 + min(4, $hits), 0.85, "iron-maelstrom", 0.25);
	}
}
