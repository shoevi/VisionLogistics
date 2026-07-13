<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\math\Vector3;
use function floor;
use function max;
use function min;

final class OutnumberedCoreEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "outnumbered_core",
			name: "&6✦ Outnumbered Core",
			rarity: EnchantRarity::COSMIC,
			maxLevel: 4,
			triggers: [EnchantTrigger::ON_ARMOR_TICK],
			baseProcChance: 1.0,
			procChancePerLevel: 0.0,
			cooldownSeconds: 2.0,
			description: "Adaptive resilience core - scales recovery based on environmental tactical pressure and enemy count.",
			applicableTargets: ["armor", "chestplate"],
			priority: 15,
			settings: [
				"scan_radius" => 8.0,
				"solo_heal" => 0.7,
				"duel_heal" => 0.5,
				"swarm_heal" => 1.0,
			]
		);
	}

	public function proc(ProcContext $context, int $level, array $runtime = []) : void{
		$actor = $context->actor;
		$radius = max(2.0, (float) $this->setting("scan_radius", 8.0));
		$enemies = 0;
		foreach($actor->getWorld()->getNearbyEntities($actor->getBoundingBox()->expandedCopy($radius, $radius, $radius), $actor) as $entity){
			if($entity instanceof Living){
				$enemies++;
			}
		}

		if($enemies >= 4){
			$heal = max(0.2, (float) $this->setting("swarm_heal", 1.0)) + (($level - 1) * 0.25);
			$actor->setHealth(min($actor->getMaxHealth(), $actor->getHealth() + $heal));
			$actor->setMotion(new Vector3($actor->getMotion()->x * 0.65, $actor->getMotion()->y, $actor->getMotion()->z * 0.65));
			ParticleFx::pulse($actor, 255, 100, 70, 10 + min(4, $level), 1.0, "outnumbered-swarm", 0.25);
		}elseif($enemies >= 2){
			$heal = max(0.2, (float) $this->setting("duel_heal", 0.5)) + (($level - 1) * 0.18);
			$actor->setHealth(min($actor->getMaxHealth(), $actor->getHealth() + $heal));
			$direction = $actor->getDirectionVector()->normalize()->multiply(0.16 + ((int) floor($level / 2) * 0.04));
			$actor->setMotion(new Vector3($direction->x, max(0.05, $actor->getMotion()->y), $direction->z));
			ParticleFx::pulse($actor, 255, 180, 80, 8 + min(3, $level), 0.8, "outnumbered-duel", 0.2);
		}else{
			$heal = max(0.2, (float) $this->setting("solo_heal", 0.7)) + (($level - 1) * 0.14);
			$actor->setHealth(min($actor->getMaxHealth(), $actor->getHealth() + $heal));
			ParticleFx::pulse($actor, 80, 240, 120, 6 + min(2, $level), 0.7, "outnumbered-solo", 0.2);
		}
	}
}
