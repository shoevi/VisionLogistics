<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\math\Vector3;
use function count;
use function max;
use function min;
use function sqrt;

final class ConfigurablePvpEnchant extends EnchantType{
	public function __construct(
		string $id,
		string $name,
		EnchantRarity $rarity,
		int $maxLevel,
		array $triggers,
		float $baseProcChance,
		float $procChancePerLevel,
		float $cooldownSeconds,
		string $description,
		array $applicableTargets,
		int $priority,
		private string $mode,
		array $settings = [],
		array $conflicts = []
	){
		parent::__construct(
			id: $id,
			name: $name,
			rarity: $rarity,
			maxLevel: $maxLevel,
			triggers: $triggers,
			baseProcChance: $baseProcChance,
			procChancePerLevel: $procChancePerLevel,
			cooldownSeconds: $cooldownSeconds,
			description: $description,
			applicableTargets: $applicableTargets,
			priority: $priority,
			conflicts: $conflicts,
			settings: $settings
		);
	}

	public function scenarioScore(ProcContext $context, int $level) : float{
		$event = $context->getEvent();
		return match($this->mode){
			"precision_execute" => $this->scorePrecisionExecute($event, $level),
			"duelist_edge" => $this->scoreDuelistEdge($context, $level),
			"cleave_burst" => $this->scoreDensityAroundVictim($event, $level, 0.16),
			"chain_arc" => $this->scoreDensityAroundVictim($event, $level, 0.14),
			"grapple_strike" => 1.0 + (($level - 1) * 0.04),
			"crater_slam" => 0.95 + (($level - 1) * 0.05),
			"surrounded_frenzy" => $this->scoreNearbyPressure($context, $level, 0.18),
			"retaliation_shell" => $this->scoreRetaliation($context, $level),
			"panic_bulwark" => $this->scorePanicBulwark($context, $level),
			"sentry_tick" => $this->scoreNearbyPressure($context, $level, 0.16),
			"siphon_guard" => $this->scoreNearbyPressure($context, $level, 0.17) + ((1.0 - ($context->actor->getHealth() / max(1.0, $context->actor->getMaxHealth()))) * 0.35),
			"suppressor_tick" => $this->scoreNearbyPressure($context, $level, 0.15),
			default => 1.0,
		};
	}

	public function proc(ProcContext $context, int $level, array $runtime = []) : void{
		match($this->mode){
			"precision_execute" => $this->procPrecisionExecute($context, $level),
			"duelist_edge" => $this->procDuelistEdge($context, $level),
			"cleave_burst" => $this->procCleaveBurst($context, $level),
			"chain_arc" => $this->procChainArc($context, $level),
			"grapple_strike" => $this->procGrappleStrike($context, $level),
			"crater_slam" => $this->procCraterSlam($context, $level),
			"surrounded_frenzy" => $this->procSurroundedFrenzy($context, $level),
			"retaliation_shell" => $this->procRetaliationShell($context, $level),
			"panic_bulwark" => $this->procPanicBulwark($context, $level),
			"sentry_tick" => $this->procSentryTick($context, $level),
			"siphon_guard" => $this->procSiphonGuard($context, $level),
			"suppressor_tick" => $this->procSuppressorTick($context, $level),
			default => null,
		};
	}

	private function scorePrecisionExecute(mixed $event, int $level) : float{
		if(!$event instanceof EntityDamageByEntityEvent){
			return 0.45;
		}
		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return 0.45;
		}
		$ratio = $victim->getHealth() / max(1.0, $victim->getMaxHealth());
		return 0.9 + ((1.0 - $ratio) * 1.0) + (($level - 1) * 0.05);
	}

	private function scoreDuelistEdge(ProcContext $context, int $level) : float{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent){
			return 0.45;
		}
		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return 0.45;
		}

		$radius = max(2.0, (float) $this->setting("duel_radius", 4.4));
		$nearby = count($this->collectNearbyLiving($victim, $radius, max(1, (int) $this->setting("duel_count_cap", 4)), [$victim, $context->actor]));
		$base = $nearby === 0 ? 1.65 : (0.85 + max(0.0, (2 - $nearby) * 0.12));
		return $base + (($level - 1) * 0.04);
	}

	private function scoreDensityAroundVictim(mixed $event, int $level, float $perTarget) : float{
		if(!$event instanceof EntityDamageByEntityEvent){
			return 0.5;
		}
		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return 0.5;
		}

		$radius = max(2.0, (float) $this->setting("radius", 3.8));
		$nearby = count($this->collectNearbyLiving($victim, $radius, 5, [$victim]));
		return 0.95 + min(0.9, $nearby * $perTarget) + (($level - 1) * 0.04);
	}

	private function scoreNearbyPressure(ProcContext $context, int $level, float $perTarget) : float{
		$radius = max(2.0, (float) $this->setting("radius", 4.5));
		$nearby = count($this->collectNearbyLiving($context->actor, $radius, 6, [$context->actor]));
		if($nearby === 0){
			return 0.0;
		}
		return 0.95 + min(0.95, $nearby * $perTarget) + (($level - 1) * 0.04);
	}

	private function scoreRetaliation(ProcContext $context, int $level) : float{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent){
			return 0.4;
		}
		$ratio = $context->actor->getHealth() / max(1.0, $context->actor->getMaxHealth());
		return 0.9 + min(0.9, $event->getBaseDamage() * 0.06) + ((1.0 - $ratio) * 0.45) + (($level - 1) * 0.04);
	}

	private function scorePanicBulwark(ProcContext $context, int $level) : float{
		$ratio = $context->actor->getHealth() / max(1.0, $context->actor->getMaxHealth());
		$radius = max(2.0, (float) $this->setting("radius", 4.4));
		$nearby = count($this->collectNearbyLiving($context->actor, $radius, 6, [$context->actor]));
		return 0.9 + ((1.0 - $ratio) * 0.9) + min(0.8, $nearby * 0.16) + (($level - 1) * 0.04);
	}

	private function procPrecisionExecute(ProcContext $context, int $level) : void{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent){
			return;
		}
		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return;
		}

		$ratio = $victim->getHealth() / max(1.0, $victim->getMaxHealth());
		$bonus = max(0.4, (float) $this->setting("base_bonus_damage", 1.3));
		$bonus += (1.0 - $ratio) * max(0.0, (float) $this->setting("execute_scale", 2.0));
		$bonus += (($level - 1) * max(0.1, (float) $this->setting("bonus_per_level", 0.35)));
		$event->setBaseDamage($event->getBaseDamage() + min(max(0.5, (float) $this->setting("max_bonus_damage", 5.8)), $bonus));

		$heal = max(0.0, (float) $this->setting("heal", 0.0));
		if($heal > 0.0){
			$context->actor->setHealth(min($context->actor->getMaxHealth(), $context->actor->getHealth() + min(2.8, $heal + (($level - 1) * 0.12))));
		}

		ParticleFx::burst($victim, 255, 90, 90, 9 + $level, 0.95, $this->id() . "-burst", 0.08, false);
		ParticleFx::arc($context->actor, $victim, 255, 120, 120, 5 + min(3, $level), $this->id() . "-arc");
	}

	private function procDuelistEdge(ProcContext $context, int $level) : void{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent){
			return;
		}
		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return;
		}
		$radius = max(2.0, (float) $this->setting("duel_radius", 4.4));
		$nearby = count($this->collectNearbyLiving($victim, $radius, max(1, (int) $this->setting("duel_count_cap", 4)), [$victim, $context->actor]));
		$bonus = $nearby === 0 ? max(0.5, (float) $this->setting("isolated_bonus", 2.2)) : max(0.2, (float) $this->setting("contested_bonus", 0.9));
		$event->setBaseDamage($event->getBaseDamage() + $bonus + (($level - 1) * 0.24));
		if($nearby === 0){
			$context->actor->setHealth(min($context->actor->getMaxHealth(), $context->actor->getHealth() + min(1.6, max(0.0, (float) $this->setting("heal", 0.6)) + (($level - 1) * 0.10))));
		}
		ParticleFx::pulse($context->actor, 255, 220, 120, 7 + $level, 0.82, $this->id() . "-self", 0.08);
		ParticleFx::arc($context->actor, $victim, 255, 230, 160, 5 + min(2, $level), $this->id() . "-arc");
	}

	private function procCleaveBurst(ProcContext $context, int $level) : void{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent){
			return;
		}
		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return;
		}

		$event->setBaseDamage($event->getBaseDamage() + max(0.4, (float) $this->setting("base_bonus_damage", 1.2)) + (($level - 1) * 0.22));
		$radius = max(1.8, (float) $this->setting("radius", 3.6));
		$splashDamage = max(0.2, (float) $this->setting("splash_damage", 1.3)) + (($level - 1) * 0.18);
		$push = max(0.05, (float) $this->setting("push_strength", 0.16));
		$targets = $this->collectNearbyLiving($victim, $radius, max(1, (int) $this->setting("max_targets", 2)), [$victim, $context->actor]);
		foreach($targets as $target){
			$target->attack(new EntityDamageByEntityEvent($context->actor, $target, EntityDamageEvent::CAUSE_ENTITY_ATTACK, $splashDamage));
			$this->pushFrom($victim, $target, $push, 0.14);
			ParticleFx::arc($victim, $target, 255, 150, 90, 5 + min(2, $level), $this->id() . "-cleave");
		}
		ParticleFx::burst($victim, 255, 150, 80, 10 + count($targets), 1.05, $this->id() . "-burst", 0.08);
	}

	private function procChainArc(ProcContext $context, int $level) : void{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent){
			return;
		}
		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return;
		}

		$event->setBaseDamage($event->getBaseDamage() + max(0.4, (float) $this->setting("base_bonus_damage", 0.9)) + (($level - 1) * 0.20));
		$chainDamage = max(0.2, (float) $this->setting("chain_damage", 1.1)) + (($level - 1) * 0.16);
		$targets = $this->collectNearbyLiving($victim, max(2.0, (float) $this->setting("radius", 4.2)), max(1, (int) $this->setting("max_targets", 2)), [$victim, $context->actor]);
		foreach($targets as $target){
			$target->attack(new EntityDamageByEntityEvent($context->actor, $target, EntityDamageEvent::CAUSE_MAGIC, $chainDamage));
			ParticleFx::arc($victim, $target, 110, 200, 255, 6 + min(2, $level), $this->id() . "-chain");
		}
		ParticleFx::burst($victim, 120, 210, 255, 8 + count($targets), 1.00, $this->id() . "-impact", 0.08, false);
	}

	private function procGrappleStrike(ProcContext $context, int $level) : void{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent){
			return;
		}
		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return;
		}

		$event->setBaseDamage($event->getBaseDamage() + max(0.4, (float) $this->setting("base_bonus_damage", 1.1)) + (($level - 1) * 0.18));
		$pull = max(0.12, (float) $this->setting("pull_strength", 0.38)) + (($level - 1) * 0.04);
		$this->pullToward($context->actor, $victim, $pull, 0.14);

		$chainTargets = $this->collectNearbyLiving($victim, max(2.0, (float) $this->setting("radius", 3.6)), max(0, (int) $this->setting("bonus_pull_targets", 0)), [$victim, $context->actor]);
		foreach($chainTargets as $target){
			$this->pullToward($context->actor, $target, $pull * 0.82, 0.12);
			ParticleFx::arc($target, $context->actor, 170, 120, 255, 5 + min(2, $level), $this->id() . "-hook");
		}
		ParticleFx::spiral($context->actor, 180, 120, 255, 1, 14 + ($level * 2), 0.85, 0.85, $this->id() . "-spiral", 0.08);
	}

	private function procCraterSlam(ProcContext $context, int $level) : void{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent){
			return;
		}
		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return;
		}

		$event->setBaseDamage($event->getBaseDamage() + max(0.5, (float) $this->setting("base_bonus_damage", 1.5)) + (($level - 1) * 0.26));
		$victim->setMotion(new Vector3(0.0, max(0.16, (float) $this->setting("lift", 0.28)) + (($level - 1) * 0.02), 0.0));
		$radius = max(2.0, (float) $this->setting("radius", 4.0));
		$shockDamage = max(0.2, (float) $this->setting("shock_damage", 1.0)) + (($level - 1) * 0.18);
		$push = max(0.10, (float) $this->setting("push_strength", 0.26)) + (($level - 1) * 0.03);
		foreach($this->collectNearbyLiving($victim, $radius, max(1, (int) $this->setting("max_targets", 3)), [$victim, $context->actor]) as $target){
			$target->attack(new EntityDamageByEntityEvent($context->actor, $target, EntityDamageEvent::CAUSE_ENTITY_ATTACK, $shockDamage));
			$this->pushFrom($victim, $target, $push, 0.20);
		}
		ParticleFx::burst($victim, 255, 175, 90, 12, 1.20, $this->id() . "-crater", 0.08);
		ParticleFx::infernoRing($victim, 10 + $level, 1.05, $this->id() . "-ring", 0.08);
	}

	private function procSurroundedFrenzy(ProcContext $context, int $level) : void{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent){
			return;
		}
		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return;
		}

		$nearby = count($this->collectNearbyLiving($victim, max(2.0, (float) $this->setting("radius", 4.4)), 5, [$victim, $context->actor]));
		$bonus = max(0.4, (float) $this->setting("base_bonus_damage", 1.0)) + ($nearby * max(0.05, (float) $this->setting("bonus_per_target", 0.35))) + (($level - 1) * 0.20);
		$event->setBaseDamage($event->getBaseDamage() + min(max(1.0, (float) $this->setting("max_bonus_damage", 5.6)), $bonus));
		$heal = max(0.0, (float) $this->setting("heal", 0.8)) + min(1.2, $nearby * 0.12);
		$context->actor->setHealth(min($context->actor->getMaxHealth(), $context->actor->getHealth() + min(2.6, $heal + (($level - 1) * 0.08))));
		ParticleFx::pulse($context->actor, 255, 85, 85, 8 + min(5, $nearby + $level), 0.95, $this->id() . "-self", 0.08);
		ParticleFx::arc($context->actor, $victim, 255, 110, 110, 5 + min(3, $level), $this->id() . "-arc");
	}

	private function procRetaliationShell(ProcContext $context, int $level) : void{
		$event = $context->getEvent();
		if(!$event instanceof EntityDamageByEntityEvent){
			return;
		}
		$attacker = $event->getDamager();
		if(!$attacker instanceof Living){
			return;
		}

		$incoming = max(0.0, $event->getBaseDamage());
		$reduction = max(0.0, (float) $this->setting("damage_reduction", 0.14)) + (($level - 1) * 0.025);
		$event->setBaseDamage($incoming * (1.0 - min(0.50, $reduction)));
		$reflect = ($incoming * max(0.1, (float) $this->setting("reflect_scale", 0.28))) + max(0.2, (float) $this->setting("flat_reflect", 0.8)) + (($level - 1) * 0.18);
		$attacker->attack(new EntityDamageByEntityEvent($context->actor, $attacker, EntityDamageEvent::CAUSE_MAGIC, min(max(0.8, (float) $this->setting("max_reflect_damage", 4.8)), $reflect)));
		$this->pushFrom($context->actor, $attacker, max(0.08, (float) $this->setting("repel_strength", 0.24)), 0.18);
		ParticleFx::burst($context->actor, 110, 220, 255, 10 + $level, 1.05, $this->id() . "-shell", 0.10);
		ParticleFx::arc($context->actor, $attacker, 120, 235, 255, 6 + min(2, $level), $this->id() . "-retaliate");
	}

	private function procPanicBulwark(ProcContext $context, int $level) : void{
		$event = $context->getEvent();
		if($event instanceof EntityDamageByEntityEvent){
			$incoming = max(0.0, $event->getBaseDamage());
			$reduction = max(0.0, (float) $this->setting("damage_reduction", 0.16)) + (($level - 1) * 0.03);
			$event->setBaseDamage($incoming * (1.0 - min(0.56, $reduction)));
		}

		$actor = $context->actor;
		$push = max(0.12, (float) $this->setting("push_strength", 0.34)) + (($level - 1) * 0.04);
		$hits = 0;
		foreach($this->collectNearbyLiving($actor, max(2.0, (float) $this->setting("radius", 4.4)), max(1, (int) $this->setting("max_targets", 4)), [$actor]) as $target){
			$this->pushFrom($actor, $target, $push, 0.22);
			$target->attack(new EntityDamageByEntityEvent($actor, $target, EntityDamageEvent::CAUSE_MAGIC, max(0.3, (float) $this->setting("burst_damage", 1.2)) + (($level - 1) * 0.16)));
			$hits++;
		}
		$heal = max(0.0, (float) $this->setting("heal", 0.6));
		if($hits > 0 && $heal > 0.0){
			$actor->setHealth(min($actor->getMaxHealth(), $actor->getHealth() + min(2.8, $heal + (($level - 1) * 0.14))));
		}
		ParticleFx::burst($actor, 255, 190, 90, 11 + min(4, $hits), 1.25, $this->id() . "-burst", 0.10);
		ParticleFx::spiral($actor, 255, 220, 120, 2, 15 + ($level * 2), 1.0, 1.0, $this->id() . "-spiral", 0.10);
	}

	private function procSentryTick(ProcContext $context, int $level) : void{
		$actor = $context->actor;
		$damage = max(0.2, (float) $this->setting("damage", 1.0)) + (($level - 1) * 0.18);
		$push = max(0.04, (float) $this->setting("push_strength", 0.12));
		$hits = 0;
		foreach($this->collectNearbyLiving($actor, max(2.0, (float) $this->setting("radius", 5.0)), max(1, (int) $this->setting("max_targets", 2)), [$actor]) as $target){
			$target->attack(new EntityDamageByEntityEvent($actor, $target, EntityDamageEvent::CAUSE_MAGIC, $damage));
			if($push > 0.0){
				$this->pushFrom($actor, $target, $push, 0.12);
			}
			ParticleFx::arc($actor, $target, 100, 200, 255, 6 + min(2, $level), $this->id() . "-beam");
			$hits++;
		}
		if($hits > 0){
			ParticleFx::pulse($actor, 100, 185, 255, 7 + $hits + $level, 0.88, $this->id() . "-self", 0.14);
		}
	}

	private function procSiphonGuard(ProcContext $context, int $level) : void{
		$actor = $context->actor;
		$damage = max(0.2, (float) $this->setting("damage", 1.0)) + (($level - 1) * 0.15);
		$heal = max(0.0, (float) $this->setting("heal", 0.7));
		$hits = 0;
		$event = $context->getEvent();
		if($event instanceof EntityDamageByEntityEvent && $event->getDamager() instanceof Living){
			$attacker = $event->getDamager();
			$attacker->attack(new EntityDamageByEntityEvent($actor, $attacker, EntityDamageEvent::CAUSE_MAGIC, $damage));
			ParticleFx::arc($actor, $attacker, 255, 95, 155, 5 + min(2, $level), $this->id() . "-primary");
			$hits++;
		}
		foreach($this->collectNearbyLiving($actor, max(2.0, (float) $this->setting("radius", 4.8)), max(1, (int) $this->setting("max_targets", 3)), [$actor]) as $target){
			$target->attack(new EntityDamageByEntityEvent($actor, $target, EntityDamageEvent::CAUSE_MAGIC, $damage));
			ParticleFx::arc($target, $actor, 255, 100, 160, 5 + min(2, $level), $this->id() . "-drain");
			$hits++;
		}
		if($hits > 0){
			$actor->setHealth(min($actor->getMaxHealth(), $actor->getHealth() + min(3.0, $heal + (($level - 1) * 0.12) + ($hits * 0.08))));
			ParticleFx::spiral($actor, 255, 105, 170, 2, 16 + ($level * 2), 1.0, 1.1, $this->id() . "-spiral", 0.12);
		}
	}

	private function procSuppressorTick(ProcContext $context, int $level) : void{
		$actor = $context->actor;
		$damage = max(0.2, (float) $this->setting("damage", 0.9)) + (($level - 1) * 0.12);
		$hits = 0;
		foreach($this->collectNearbyLiving($actor, max(2.0, (float) $this->setting("radius", 4.8)), max(1, (int) $this->setting("max_targets", 3)), [$actor]) as $target){
			$target->setMotion(new Vector3(0.0, min(0.04, $target->getMotion()->y), 0.0));
			$target->attack(new EntityDamageByEntityEvent($actor, $target, EntityDamageEvent::CAUSE_MAGIC, $damage));
			ParticleFx::arc($actor, $target, 120, 255, 240, 5 + min(2, $level), $this->id() . "-lock");
			$hits++;
		}
		if($hits > 0){
			ParticleFx::pulse($actor, 110, 255, 240, 7 + $hits + $level, 0.92, $this->id() . "-self", 0.16);
		}
	}

	/**
	 * @param list<Living> $exclude
	 * @return list<Living>
	 */
	private function collectNearbyLiving(Living $center, float $radius, int $maxTargets, array $exclude = []) : array{
		$targets = [];
		foreach($center->getWorld()->getNearbyEntities($center->getBoundingBox()->expandedCopy($radius, $radius, $radius), $center) as $entity){
			if(!$entity instanceof Living || $this->isExcluded($entity, $exclude)){
				continue;
			}
			$targets[] = $entity;
			if(count($targets) >= $maxTargets){
				break;
			}
		}
		return $targets;
	}

	/**
	 * @param list<Living> $exclude
	 */
	private function isExcluded(Living $entity, array $exclude) : bool{
		foreach($exclude as $blocked){
			if($entity === $blocked){
				return true;
			}
		}
		return false;
	}

	private function pushFrom(Living $origin, Living $target, float $strength, float $y) : void{
		$dx = $target->getLocation()->x - $origin->getLocation()->x;
		$dz = $target->getLocation()->z - $origin->getLocation()->z;
		$distance = sqrt(($dx * $dx) + ($dz * $dz));
		if($distance <= 0.001){
			return;
		}
		$target->setMotion(new Vector3(($dx / $distance) * $strength, $y, ($dz / $distance) * $strength));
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