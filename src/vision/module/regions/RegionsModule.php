<?php

declare(strict_types=1);

namespace vision\module\regions;

use pocketmine\command\Command;
use pocketmine\entity\projectile\Projectile;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use pocketmine\world\Position;
use RuntimeException;
use vision\command\RegionCommand;
use vision\module\AbstractModule;
use vision\module\ModuleContext;
use function array_keys;
use function count;
use function file_get_contents;
use function file_put_contents;
use function floor;
use function is_array;
use function is_dir;
use function json_decode;
use function json_encode;
use function mkdir;
use function rtrim;
use function strtolower;
use function trim;
use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const LOCK_EX;

final class RegionsModule extends AbstractModule implements Listener{
	private const FLAG_PVP = "pvp";
	private const FLAG_BUILD = "build";
	private const FLAG_EDIT = "edit";

	private ?Command $command = null;
	private string $storagePath = "";

	/**
	 * @var array<string, mixed>
	 */
	private array $config = [];

	/**
	 * @var array<string, array<string, mixed>>
	 */
	private array $regions = [];

	/**
	 * @var array<string, array{world: string, x: int, y: int, z: int}>
	 */
	private array $pos1Selections = [];

	/**
	 * @var array<string, array{world: string, x: int, y: int, z: int}>
	 */
	private array $pos2Selections = [];

	protected function boot(ModuleContext $context) : void{
		$this->config = $context->getJsonResource("vision/modules/regions.json");
		$this->storagePath = rtrim($context->getDataFolder(), "\\/") . DIRECTORY_SEPARATOR . "data" . DIRECTORY_SEPARATOR . "regions.json";
		$this->loadRegions();

		$this->command = new RegionCommand($this, $this->config);
		$this->command->setPermission("vision.regions.use");
		$context->getServer()->getCommandMap()->register("vision", $this->command);
		$context->getLogger()->info((string) ($this->config["messages"]["ready"] ?? "Regions module ready"));
	}

	public function onDisable() : void{
		if($this->command !== null){
			$this->command->unregister($this->getContext()->getServer()->getCommandMap());
			$this->command = null;
		}

		$this->pos1Selections = [];
		$this->pos2Selections = [];
	}

	public function onBlockBreak(BlockBreakEvent $event) : void{
		if($this->isBuildAllowedAt($event->getBlock()->getPosition())){
			return;
		}

		$event->cancel();
		$event->getPlayer()->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["build_denied"] ?? "&cYou cannot build in this region.")));
	}

	public function onBlockPlace(BlockPlaceEvent $event) : void{
		$worldName = $event->getPlayer()->getWorld()->getFolderName();
		foreach($event->getTransaction()->getBlocks() as [$x, $y, $z, $block]){
			if($this->isBuildAllowed($worldName, (float) $x, (float) $y, (float) $z)){
				continue;
			}

			$event->cancel();
			$event->getPlayer()->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["build_denied"] ?? "&cYou cannot build in this region.")));
			return;
		}
	}

	public function onPlayerInteract(PlayerInteractEvent $event) : void{
		$action = $event->getAction();
		if($action !== PlayerInteractEvent::RIGHT_CLICK_BLOCK && $action !== PlayerInteractEvent::LEFT_CLICK_BLOCK){
			return;
		}

		if($this->isEditAllowedAt($event->getBlock()->getPosition())){
			return;
		}

		$event->cancel();
		$event->setUseBlock(false);
		$event->setUseItem(false);
		$event->getPlayer()->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["edit_denied"] ?? "&cYou cannot edit this region.")));
	}

	public function onEntityDamageByEntity(EntityDamageByEntityEvent $event) : void{
		$victim = $event->getEntity();
		if(!$victim instanceof Player){
			return;
		}

		$damager = $event->getDamager();
		$attacker = null;
		if($damager instanceof Player){
			$attacker = $damager;
		}elseif($damager instanceof Projectile){
			$owner = $damager->getOwningEntity();
			if($owner instanceof Player){
				$attacker = $owner;
			}
		}

		if($attacker === null){
			return;
		}

		if($this->isPvpEnabledAt($victim->getPosition()) && $this->isPvpEnabledAt($attacker->getPosition())){
			return;
		}

		$event->cancel();
		$attacker->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["pvp_denied"] ?? "&cPvP is disabled in this region.")));
	}

	public function setSelectionPos1(Player $player, Position $position) : void{
		$this->pos1Selections[strtolower($player->getName())] = $this->toSelection($position);
	}

	public function setSelectionPos2(Player $player, Position $position) : void{
		$this->pos2Selections[strtolower($player->getName())] = $this->toSelection($position);
	}

	public function createRegionFromSelection(Player $player, string $name, int $priority = 0) : array{
		$key = strtolower($player->getName());
		$pos1 = $this->pos1Selections[$key] ?? null;
		$pos2 = $this->pos2Selections[$key] ?? null;
		if($pos1 === null || $pos2 === null){
			throw new RuntimeException((string) ($this->config["messages"]["selection_missing"] ?? "Set both positions first with /region pos1 and /region pos2."));
		}
		if(strtolower($pos1["world"]) !== strtolower($pos2["world"])){
			throw new RuntimeException((string) ($this->config["messages"]["selection_world_mismatch"] ?? "Both positions must be in the same world."));
		}

		return $this->createRegion($name, $pos1["world"], $pos1["x"], $pos1["y"], $pos1["z"], $pos2["x"], $pos2["y"], $pos2["z"], $priority);
	}

	public function createRegion(string $name, string $world, int $x1, int $y1, int $z1, int $x2, int $y2, int $z2, int $priority = 0) : array{
		$regionName = trim($name);
		if($regionName === ""){
			throw new RuntimeException((string) ($this->config["messages"]["name_required"] ?? "Region name cannot be empty."));
		}
		$key = strtolower($regionName);
		if(isset($this->regions[$key])){
			throw new RuntimeException((string) ($this->config["messages"]["region_exists"] ?? "That region already exists."));
		}

		$defaults = $this->defaultFlags();
		$region = [
			"name" => $regionName,
			"world" => trim($world),
			"min_x" => min($x1, $x2),
			"max_x" => max($x1, $x2),
			"min_y" => min($y1, $y2),
			"max_y" => max($y1, $y2),
			"min_z" => min($z1, $z2),
			"max_z" => max($z1, $z2),
			"priority" => $priority,
			"flags" => [
				self::FLAG_PVP => (bool) ($defaults[self::FLAG_PVP] ?? true),
				self::FLAG_BUILD => (bool) ($defaults[self::FLAG_BUILD] ?? true),
				self::FLAG_EDIT => (bool) ($defaults[self::FLAG_EDIT] ?? true),
			],
		];

		$this->regions[$key] = $region;
		$this->saveRegions();
		return $region;
	}

	public function deleteRegion(string $name) : void{
		$key = strtolower(trim($name));
		if(!isset($this->regions[$key])){
			throw new RuntimeException((string) ($this->config["messages"]["region_missing"] ?? "That region does not exist."));
		}

		unset($this->regions[$key]);
		$this->saveRegions();
	}

	public function setRegionFlag(string $name, string $flag, bool $value) : array{
		$key = strtolower(trim($name));
		if(!isset($this->regions[$key])){
			throw new RuntimeException((string) ($this->config["messages"]["region_missing"] ?? "That region does not exist."));
		}

		$normalizedFlag = $this->normalizeFlag($flag);
		$this->regions[$key]["flags"][$normalizedFlag] = $value;
		$this->saveRegions();
		return $this->regions[$key];
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function listRegions() : array{
		$regions = [];
		foreach($this->regions as $region){
			$regions[] = $region;
		}
		return $regions;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getRegionByName(string $name) : ?array{
		$key = strtolower(trim($name));
		return $this->regions[$key] ?? null;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getTopRegionAt(Position $position) : ?array{
		$regions = $this->getApplicableRegions($position->getWorld()->getFolderName(), $position->getX(), $position->getY(), $position->getZ());
		return $regions[0] ?? null;
	}

	public function isPvpEnabledAt(Position $position) : bool{
		return $this->resolveFlagValue($position->getWorld()->getFolderName(), $position->getX(), $position->getY(), $position->getZ(), self::FLAG_PVP, true);
	}

	public function isBuildAllowedAt(Position $position) : bool{
		return $this->resolveFlagValue($position->getWorld()->getFolderName(), $position->getX(), $position->getY(), $position->getZ(), self::FLAG_BUILD, true);
	}

	public function isEditAllowedAt(Position $position) : bool{
		return $this->resolveFlagValue($position->getWorld()->getFolderName(), $position->getX(), $position->getY(), $position->getZ(), self::FLAG_EDIT, true);
	}

	public function isPvpEnabled(string $worldName, float $x, float $y, float $z) : bool{
		return $this->resolveFlagValue($worldName, $x, $y, $z, self::FLAG_PVP, true);
	}

	public function isBuildAllowed(string $worldName, float $x, float $y, float $z) : bool{
		return $this->resolveFlagValue($worldName, $x, $y, $z, self::FLAG_BUILD, true);
	}

	public function isEditAllowed(string $worldName, float $x, float $y, float $z) : bool{
		return $this->resolveFlagValue($worldName, $x, $y, $z, self::FLAG_EDIT, true);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getConfig() : array{
		return $this->config;
	}

	/**
	 * @return array<string, bool>
	 */
	private function defaultFlags() : array{
		$defaults = (array) ($this->config["default_flags"] ?? []);
		return [
			self::FLAG_PVP => (bool) ($defaults[self::FLAG_PVP] ?? true),
			self::FLAG_BUILD => (bool) ($defaults[self::FLAG_BUILD] ?? true),
			self::FLAG_EDIT => (bool) ($defaults[self::FLAG_EDIT] ?? true),
		];
	}

	private function normalizeFlag(string $flag) : string{
		$normalized = strtolower(trim($flag));
		if($normalized !== self::FLAG_PVP && $normalized !== self::FLAG_BUILD && $normalized !== self::FLAG_EDIT){
			throw new RuntimeException((string) ($this->config["messages"]["flag_invalid"] ?? "Unknown flag. Use: pvp, build, edit."));
		}

		return $normalized;
	}

	private function resolveFlagValue(string $worldName, float $x, float $y, float $z, string $flag, bool $default) : bool{
		$regions = $this->getApplicableRegions($worldName, $x, $y, $z);
		if($regions === []){
			return $default;
		}

		foreach($regions as $region){
			$value = $region["flags"][$flag] ?? null;
			if($value === null){
				continue;
			}
			return (bool) $value;
		}

		return $default;
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function getApplicableRegions(string $worldName, float $x, float $y, float $z) : array{
		$worldKey = strtolower(trim($worldName));
		$fx = (int) floor($x);
		$fy = (int) floor($y);
		$fz = (int) floor($z);

		$matches = [];
		foreach($this->regions as $region){
			if(strtolower((string) ($region["world"] ?? "")) !== $worldKey){
				continue;
			}

			if($fx < (int) $region["min_x"] || $fx > (int) $region["max_x"]){
				continue;
			}
			if($fy < (int) $region["min_y"] || $fy > (int) $region["max_y"]){
				continue;
			}
			if($fz < (int) $region["min_z"] || $fz > (int) $region["max_z"]){
				continue;
			}

			$matches[] = $region;
		}

		if(count($matches) <= 1){
			return $matches;
		}

		usort($matches, static function(array $a, array $b) : int{
			$priorityDiff = ((int) ($b["priority"] ?? 0)) <=> ((int) ($a["priority"] ?? 0));
			if($priorityDiff !== 0){
				return $priorityDiff;
			}

			$volumeA = ((int) $a["max_x"] - (int) $a["min_x"] + 1) * ((int) $a["max_y"] - (int) $a["min_y"] + 1) * ((int) $a["max_z"] - (int) $a["min_z"] + 1);
			$volumeB = ((int) $b["max_x"] - (int) $b["min_x"] + 1) * ((int) $b["max_y"] - (int) $b["min_y"] + 1) * ((int) $b["max_z"] - (int) $b["min_z"] + 1);
			if($volumeA !== $volumeB){
				return $volumeA <=> $volumeB;
			}

			return ((string) ($a["name"] ?? "")) <=> ((string) ($b["name"] ?? ""));
		});

		return $matches;
	}

	/**
	 * @return array{world: string, x: int, y: int, z: int}
	 */
	private function toSelection(Position $position) : array{
		$vector = $position->asVector3()->floor();
		return [
			"world" => $position->getWorld()->getFolderName(),
			"x" => $vector->getFloorX(),
			"y" => $vector->getFloorY(),
			"z" => $vector->getFloorZ(),
		];
	}

	private function loadRegions() : void{
		$dataFolder = rtrim($this->getContext()->getDataFolder(), "\\/") . DIRECTORY_SEPARATOR . "data";
		if(!is_dir($dataFolder) && !mkdir($dataFolder, 0777, true) && !is_dir($dataFolder)){
			throw new RuntimeException("Unable to create regions data directory");
		}

		if(!is_file($this->storagePath)){
			$this->seedDefaults();
			$this->saveRegions();
			return;
		}

		$contents = file_get_contents($this->storagePath);
		if($contents === false){
			throw new RuntimeException("Unable to read regions storage");
		}

		$decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
		if(!is_array($decoded)){
			throw new RuntimeException("Regions storage must contain a JSON object");
		}

		$this->regions = [];
		foreach((array) ($decoded["regions"] ?? []) as $region){
			if(!is_array($region)){
				continue;
			}

			$name = trim((string) ($region["name"] ?? ""));
			$world = trim((string) ($region["world"] ?? ""));
			if($name === "" || $world === ""){
				continue;
			}

			$key = strtolower($name);
			$this->regions[$key] = [
				"name" => $name,
				"world" => $world,
				"min_x" => (int) ($region["min_x"] ?? 0),
				"max_x" => (int) ($region["max_x"] ?? 0),
				"min_y" => (int) ($region["min_y"] ?? 0),
				"max_y" => (int) ($region["max_y"] ?? 0),
				"min_z" => (int) ($region["min_z"] ?? 0),
				"max_z" => (int) ($region["max_z"] ?? 0),
				"priority" => (int) ($region["priority"] ?? 0),
				"flags" => [
					self::FLAG_PVP => (bool) (($region["flags"][self::FLAG_PVP] ?? null) ?? true),
					self::FLAG_BUILD => (bool) (($region["flags"][self::FLAG_BUILD] ?? null) ?? true),
					self::FLAG_EDIT => (bool) (($region["flags"][self::FLAG_EDIT] ?? null) ?? true),
				],
			];
		}
	}

	private function seedDefaults() : void{
		$this->regions = [];
		foreach((array) ($this->config["default_regions"] ?? []) as $region){
			if(!is_array($region)){
				continue;
			}

			$name = trim((string) ($region["name"] ?? ""));
			$world = trim((string) ($region["world"] ?? ""));
			$min = $region["min"] ?? null;
			$max = $region["max"] ?? null;
			if($name === "" || $world === "" || !is_array($min) || !is_array($max)){
				continue;
			}

			$this->regions[strtolower($name)] = [
				"name" => $name,
				"world" => $world,
				"min_x" => min((int) ($min["x"] ?? 0), (int) ($max["x"] ?? 0)),
				"max_x" => max((int) ($min["x"] ?? 0), (int) ($max["x"] ?? 0)),
				"min_y" => min((int) ($min["y"] ?? 0), (int) ($max["y"] ?? 0)),
				"max_y" => max((int) ($min["y"] ?? 0), (int) ($max["y"] ?? 0)),
				"min_z" => min((int) ($min["z"] ?? 0), (int) ($max["z"] ?? 0)),
				"max_z" => max((int) ($min["z"] ?? 0), (int) ($max["z"] ?? 0)),
				"priority" => (int) ($region["priority"] ?? 0),
				"flags" => [
					self::FLAG_PVP => (bool) ($region["flags"][self::FLAG_PVP] ?? true),
					self::FLAG_BUILD => (bool) ($region["flags"][self::FLAG_BUILD] ?? true),
					self::FLAG_EDIT => (bool) ($region["flags"][self::FLAG_EDIT] ?? true),
				],
			];
		}
	}

	private function saveRegions() : void{
		$data = [
			"regions" => array_values($this->regions),
		];
		$json = json_encode($data, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
		if($json === false || file_put_contents($this->storagePath, $json . PHP_EOL, LOCK_EX) === false){
			throw new RuntimeException("Unable to write regions storage");
		}
	}
}
