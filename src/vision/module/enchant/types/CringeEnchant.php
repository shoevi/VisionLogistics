<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\color\Color;
use pocketmine\entity\Living;
use pocketmine\entity\Location;
use pocketmine\entity\object\FireworkRocket;
use pocketmine\block\utils\DyeColor;
use pocketmine\event\entity\EntityDamageByChildEntityEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\ProjectileHitEntityEvent;
use pocketmine\event\entity\ProjectileHitEvent;
use pocketmine\item\FireworkRocketExplosion;
use pocketmine\item\FireworkRocketType;
use pocketmine\world\particle\EnchantParticle;
use pocketmine\world\particle\ExplodeParticle;
use pocketmine\math\Vector3;
use pocketmine\world\particle\FlameParticle;
use pocketmine\world\sound\ExplodeSound;
use pocketmine\world\sound\FireworkCrackleSound;
use pocketmine\world\sound\FireworkExplosionSound;
use pocketmine\world\sound\FireworkLaunchSound;
use pocketmine\world\World;
use function cos;
use function max;
use function min;
use function pi;
use function random_int;
use function sin;
use function sqrt;

final class CringeEnchant extends EnchantType{
	public function __construct(){
		parent::__construct(
			id: "cringe",
			name: "&6✦ Cringe",
			rarity: EnchantRarity::COSMIC,
			maxLevel: 1,
			triggers: [EnchantTrigger::ON_HIT, EnchantTrigger::ON_PROJECTILE_HIT],
			baseProcChance: 0.11,
			procChancePerLevel: 0.0,
			cooldownSeconds: 0.0,
			description: "Unstable explosive burst that detonates into randomized fire sigils.",
			applicableTargets: ["weapon", "sword", "axe", "bow"],
			priority: 44,
			settings: [
				"bonus_damage" => 2.8,
				"splash_damage" => 1.6,
				"splash_radius" => 2.8,
				"max_splash_targets" => 3,
			]
		);
	}

	public function shouldProc(ProcContext $context, int $level, float $roll, array $runtime = []) : bool{
		if($context->trigger === EnchantTrigger::ON_PROJECTILE_HIT){
			return true;
		}
		$event = $context->getEvent();
		if($context->trigger === EnchantTrigger::ON_HIT && $event instanceof EntityDamageByChildEntityEvent){
			return false;
		}

		return parent::shouldProc($context, $level, $roll, $runtime);
	}

	public function proc(ProcContext $context, int $level, array $runtime = []) : void{
		$event = $context->getEvent();
		if($event instanceof ProjectileHitEvent){
			$impact = $event->getRayTraceResult()->hitVector;
			$world = $event->getEntity()->getWorld();
			$livingVictim = $event instanceof ProjectileHitEntityEvent ? $event->getEntityHit() : null;
			if($livingVictim instanceof Living){
				$livingVictim->attack(new EntityDamageByEntityEvent($context->actor, $livingVictim, EntityDamageEvent::CAUSE_ENTITY_ATTACK, max(0.0, (float) $this->setting("bonus_damage", 2.8))));
				$this->applySplashDamage($context, $livingVictim);
				$impact = $livingVictim->getPosition()->add(0.0, 1.0, 0.0);
			}

			$this->spawnRandomFireShapeAt($world, $impact);
			$this->spawnFireworkFxAt($world, $impact);
			$world->addSound($impact, new ExplodeSound());
			return;
		}

		if(!$event instanceof EntityDamageByEntityEvent){
			return;
		}

		$victim = $event->getEntity();
		if(!$victim instanceof Living){
			return;
		}

		$event->setBaseDamage($event->getBaseDamage() + max(0.0, (float) $this->setting("bonus_damage", 2.8)));
		$this->applySplashDamage($context, $victim);
		$this->spawnRandomFireShapeAt($victim->getWorld(), $victim->getPosition()->add(0.0, 1.0, 0.0));
		$this->spawnFireworkFxAt($victim->getWorld(), $victim->getPosition()->add(0.0, 1.1, 0.0));
		$victim->getWorld()->addSound($victim->getLocation(), new ExplodeSound());
		ParticleFx::pulse($victim, 255, 130, 40, 11, 1.0, "cringe-core", 0.08);
	}

	private function applySplashDamage(ProcContext $context, Living $victim) : void{
		$radius = max(1.0, (float) $this->setting("splash_radius", 2.8));
		$maxTargets = max(1, (int) $this->setting("max_splash_targets", 3));
		$splashDamage = max(0.1, (float) $this->setting("splash_damage", 1.6));
		$hits = 0;
		foreach($victim->getWorld()->getNearbyEntities($victim->getBoundingBox()->expandedCopy($radius, $radius, $radius), $victim) as $entity){
			if(!$entity instanceof Living || $entity === $context->actor){
				continue;
			}

			$dx = $entity->getLocation()->x - $victim->getLocation()->x;
			$dz = $entity->getLocation()->z - $victim->getLocation()->z;
			$distance = sqrt(($dx * $dx) + ($dz * $dz));
			if($distance <= 0.001){
				continue;
			}

			$entity->attack(new EntityDamageByEntityEvent($context->actor, $entity, EntityDamageEvent::CAUSE_ENTITY_ATTACK, $splashDamage));
			$entity->setMotion(new Vector3(($dx / $distance) * 0.25, 0.12, ($dz / $distance) * 0.25));
			$hits++;
			if($hits >= $maxTargets){
				break;
			}
		}
	}

	private function spawnRandomFireShapeAt(World $world, Vector3 $center) : void{
		$particle = new FlameParticle();
		$shape = random_int(1, 4);

		if($shape === 1){
			for($i = 0; $i < 12; $i++){
				$angle = (2.0 * pi() * $i) / 12.0;
				$world->addParticle(new Vector3($center->x + (cos($angle) * 1.15), $center->y, $center->z + (sin($angle) * 1.15)), $particle);
			}
			return;
		}

		if($shape === 2){
			$offsets = [[0.0, 0.0], [0.5, 0.5], [1.0, 1.0], [-0.5, -0.5], [-1.0, -1.0], [0.5, -0.5], [1.0, -1.0], [-0.5, 0.5], [-1.0, 1.0]];
			foreach($offsets as [$x, $z]){
				$world->addParticle(new Vector3($center->x + $x, $center->y, $center->z + $z), $particle);
			}
			return;
		}

		if($shape === 3){
			for($i = 0; $i < 10; $i++){
				$t = $i / 9.0;
				$radius = 0.25 + ($t * 1.1);
				$angle = 3.0 * pi() * $t;
				$world->addParticle(new Vector3($center->x + (cos($angle) * $radius), $center->y + ($t * 0.45), $center->z + (sin($angle) * $radius)), $particle);
			}
			return;
		}

		$plus = [[0.0, 0.0], [0.55, 0.0], [1.1, 0.0], [-0.55, 0.0], [-1.1, 0.0], [0.0, 0.55], [0.0, 1.1], [0.0, -0.55], [0.0, -1.1]];
		foreach($plus as [$x, $z]){
			$world->addParticle(new Vector3($center->x + $x, $center->y, $center->z + $z), $particle);
		}
	}

	private function spawnFireworkFxAt(World $world, Vector3 $center) : void{
		$spark = new EnchantParticle(new Color(random_int(80, 255), random_int(80, 255), random_int(80, 255), 255));
		$explode = new ExplodeParticle();

		$starExplosion = new FireworkRocketExplosion(
			FireworkRocketType::STAR,
			[DyeColor::RED(), DyeColor::ORANGE(), DyeColor::YELLOW()],
			[DyeColor::WHITE()],
			true,
			true
		);
		$firework = new FireworkRocket(
			Location::fromObject($center, $world, 0.0, 0.0),
			2,
			[$starExplosion]
		);
		$firework->spawnToAll();

		$world->addSound($center, new FireworkLaunchSound());
		$world->addSound($center, new FireworkExplosionSound());
		$world->addSound($center, new FireworkCrackleSound());

		for($i = 0; $i < 12; $i++){
			$angle = (2.0 * pi() * $i) / 12.0;
			$radius = 0.45 + (random_int(0, 100) / 100.0) * 1.15;
			$height = (random_int(0, 100) / 100.0) * 0.7;
			$point = new Vector3($center->x + (cos($angle) * $radius), $center->y + $height, $center->z + (sin($angle) * $radius));
			$world->addParticle($point, $spark);
			if($i % 3 === 0){
				$world->addParticle($point, $explode);
			}
		}
	}
}
