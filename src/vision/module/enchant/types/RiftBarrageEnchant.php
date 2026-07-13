<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\projectile\Projectile;
use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByChildEntityEvent;
use pocketmine\math\Vector3;
use function abs;
use function floor;
use function max;
use function min;
use function sqrt;

final class RiftBarrageEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "rift_barrage",
			name: "&5✦ Rift Barrage",
			rarity: EnchantRarity::LEGENDARY,
			maxLevel: 5,
			triggers: [EnchantTrigger::ON_PROJECTILE_HIT],
			baseProcChance: 0.15,
			procChancePerLevel: 0.025,
			cooldownSeconds: 2.6,
			description: "Dimensional rift engine - projectiles rupture space with velocity-scaled cascading devastation.",
			applicableTargets: ["bow"],
			priority: 55,
			settings: [
				"velocity_damage_scale" => 3.6,
				"max_bonus_damage" => 6.5,
				"recoil_scale" => 0.35,
			]
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByChildEntityEvent || !$event->getChild() instanceof Projectile){
			return 0.5;
		}

		$motion = $event->getChild()->getMotion();
		$speed = sqrt(($motion->x * $motion->x) + ($motion->y * $motion->y) + ($motion->z * $motion->z));
		return 0.85 + min(1.2, ($speed * 0.9)) + (($level - 1) * 0.04);
	}

	public function proc(ProcContext $context, int $level, array $runtime = []) : void{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByChildEntityEvent || !$event->getChild() instanceof Projectile){
			return;
		}

		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return;
		}

		$motion = $event->getChild()->getMotion();
		$speed = sqrt(($motion->x * $motion->x) + ($motion->y * $motion->y) + ($motion->z * $motion->z));
		$bonus = ($speed * (float) $this->setting("velocity_damage_scale", 3.6)) + (($level - 1) * 0.45);
		$bonus = min(max(0.0, (float) $this->setting("max_bonus_damage", 6.5)), max(0.0, $bonus));
		$event->setBaseDamage($event->getBaseDamage() + $bonus);

		$recoilScale = max(0.1, min(0.65, (float) $this->setting("recoil_scale", 0.35) + (($level - 1) * 0.04)));
		$xDir = $motion->x === 0.0 ? 0.0 : ($motion->x / abs($motion->x));
		$zDir = $motion->z === 0.0 ? 0.0 : ($motion->z / abs($motion->z));
		$victim->setMotion(new Vector3($xDir * $recoilScale, max(0.22, $motion->y * 0.22), $zDir * $recoilScale));
		ParticleFx::pulse($victim, 160, 80, 255, 8 + min(3, (int) floor(($level - 1) / 2)), 0.8 + ($level * 0.05), "rift-impact");
	}
}
