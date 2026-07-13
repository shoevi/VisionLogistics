<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\color\Color;
use pocketmine\entity\Living;
use pocketmine\math\Vector3;
use pocketmine\world\particle\DustParticle;
use pocketmine\world\particle\EnchantParticle;
use pocketmine\world\particle\ExplodeParticle;
use pocketmine\world\particle\FlameParticle;
use function cos;
use function max;
use function microtime;
use function min;
use function pi;
use function random_int;
use function sin;
use function strtolower;

final class ParticleFx{
	/**
	 * @var array<string, float>
	 */
	private static array $throttle = [];

	public static function pulse(Living $entity, int $r, int $g, int $b, int $count = 8, float $radius = 0.85, string $channel = "pulse", float $cooldown = 0.10) : void{
		if(!self::allow($entity, $channel, $cooldown)){
			return;
		}

		$count = max(4, min(14, $count));
		$radius = max(0.2, min(2.0, $radius));
		$world = $entity->getWorld();
		$center = $entity->getPosition()->add(0.0, 1.0, 0.0);
		$particle = new DustParticle(new Color(max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b))));
		for($i = 0; $i < $count; $i++){
			$angle = (6.283185307179586 * $i) / $count;
			$x = $center->x + (cos($angle) * $radius);
			$z = $center->z + (sin($angle) * $radius);
			$world->addParticle(new Vector3($x, $center->y, $z), $particle);
		}
	}

	public static function arc(Living $from, Living $to, int $r, int $g, int $b, int $steps = 6, string $channel = "arc", float $cooldown = 0.08) : void{
		if(!self::allow($from, $channel, $cooldown)){
			return;
		}

		$steps = max(3, min(10, $steps));
		$fromPos = $from->getPosition()->add(0.0, 1.0, 0.0);
		$toPos = $to->getPosition()->add(0.0, 1.0, 0.0);
		$dx = ($toPos->x - $fromPos->x) / $steps;
		$dy = ($toPos->y - $fromPos->y) / $steps;
		$dz = ($toPos->z - $fromPos->z) / $steps;
		$world = $from->getWorld();
		$particle = new DustParticle(new Color(max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b))));
		for($i = 1; $i <= $steps; $i++){
			$world->addParticle(new Vector3($fromPos->x + ($dx * $i), $fromPos->y + ($dy * $i), $fromPos->z + ($dz * $i)), $particle);
		}
	}

	public static function spiral(Living $entity, int $r, int $g, int $b, int $turns = 2, int $points = 18, float $radius = 1.1, float $height = 1.2, string $channel = "spiral", float $cooldown = 0.10) : void{
		if(!self::allow($entity, $channel, $cooldown)){
			return;
		}

		$turns = max(1, min(4, $turns));
		$points = max(10, min(36, $points));
		$radius = max(0.3, min(2.6, $radius));
		$height = max(0.4, min(2.6, $height));
		$center = $entity->getPosition()->add(0.0, 0.4, 0.0);
		$world = $entity->getWorld();
		$particle = new DustParticle(new Color(max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b))));
		for($i = 0; $i < $points; $i++){
			$progress = $i / max(1, $points - 1);
			$angle = (2.0 * pi() * $turns * $progress);
			$currentRadius = 0.25 + ($radius * $progress);
			$world->addParticle(
				new Vector3(
					$center->x + (cos($angle) * $currentRadius),
					$center->y + ($height * $progress),
					$center->z + (sin($angle) * $currentRadius)
				),
				$particle
			);
		}
	}

	public static function burst(Living $entity, int $r, int $g, int $b, int $points = 12, float $radius = 1.3, string $channel = "burst", float $cooldown = 0.10, bool $explosive = true) : void{
		if(!self::allow($entity, $channel, $cooldown)){
			return;
		}

		$points = max(6, min(20, $points));
		$radius = max(0.4, min(2.8, $radius));
		$center = $entity->getPosition()->add(0.0, 1.0, 0.0);
		$world = $entity->getWorld();
		$dust = new DustParticle(new Color(max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b))));
		$spark = new EnchantParticle(new Color(max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b)), 255));
		$explode = new ExplodeParticle();
		for($i = 0; $i < $points; $i++){
			$angle = (2.0 * pi() * $i) / $points;
			$jitter = random_int(75, 125) / 100.0;
			$height = random_int(0, 90) / 100.0;
			$point = new Vector3($center->x + (cos($angle) * $radius * $jitter), $center->y + $height, $center->z + (sin($angle) * $radius * $jitter));
			$world->addParticle($point, $dust);
			$world->addParticle($point, $spark);
			if($explosive && $i % 4 === 0){
				$world->addParticle($point, $explode);
			}
		}
	}

	public static function infernoRing(Living $entity, int $count = 10, float $radius = 1.15, string $channel = "inferno-ring", float $cooldown = 0.10) : void{
		if(!self::allow($entity, $channel, $cooldown)){
			return;
		}

		$count = max(6, min(18, $count));
		$radius = max(0.4, min(2.2, $radius));
		$center = $entity->getPosition()->add(0.0, 0.9, 0.0);
		$world = $entity->getWorld();
		$flame = new FlameParticle();
		for($i = 0; $i < $count; $i++){
			$angle = (2.0 * pi() * $i) / $count;
			$world->addParticle(new Vector3($center->x + (cos($angle) * $radius), $center->y + ((($i % 2) === 0) ? 0.15 : 0.0), $center->z + (sin($angle) * $radius)), $flame);
		}
	}

	private static function allow(Living $entity, string $channel, float $cooldown) : bool{
		$key = strtolower((string) $entity->getId()) . ":" . $channel;
		$now = microtime(true);
		$next = self::$throttle[$key] ?? 0.0;
		if($now < $next){
			return false;
		}
		self::$throttle[$key] = $now + max(0.02, $cooldown);
		return true;
	}
}
