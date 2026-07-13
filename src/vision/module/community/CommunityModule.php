<?php

declare(strict_types=1);

namespace vision\module\community;

use pocketmine\color\Color;
use pocketmine\entity\Location;
use pocketmine\entity\Villager;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\scheduler\TaskHandler;
use pocketmine\utils\TextFormat;
use pocketmine\world\particle\FloatingTextParticle;
use pocketmine\world\particle\FlameParticle;
use pocketmine\world\particle\HugeExplodeParticle;
use pocketmine\world\particle\InstantEnchantParticle;
use pocketmine\world\particle\Particle;
use pocketmine\world\particle\PortalParticle;
use pocketmine\world\sound\BellRingSound;
use pocketmine\world\sound\ExplodeSound;
use pocketmine\world\sound\FireworkLaunchSound;
use pocketmine\world\sound\PopSound;
use pocketmine\world\sound\Sound;
use pocketmine\world\sound\XpLevelUpSound;
use pocketmine\world\World;
use RuntimeException;
use vision\module\AbstractModule;
use vision\module\faction\FactionModule;
use vision\module\ModuleContext;
use vision\module\rank\RankModule;
use vision\module\store\StoreModule;
use function array_slice;
use function count;
use function implode;
use function is_array;
use function is_string;
use function max;
use function min;
use function trim;

final class CommunityModule extends AbstractModule implements Listener{
	private ?TaskHandler $boardTask = null;

	private ?TaskHandler $ambientTask = null;

	private int $ambientIndex = 0;

	/**
	 * @var array<string, mixed>
	 */
	private array $config = [];

	/**
	 * @var array<string, array{world: World, position: Vector3, title: string, type: string, limit: int, particle: FloatingTextParticle, lines: array<int, string>}>
	 */
	private array $boards = [];

	/**
	 * @var array<int, array<string, mixed>>
	 */
	private array $npcs = [];

	/**
	 * @var array<string, World>
	 */
	private array $lockedWorlds = [];

	protected function boot(ModuleContext $context) : void{
		$this->config = $context->getJsonResource("vision/modules/community.json");
		$this->spawnNpcs();
		$this->refreshBoards();

		$this->boardTask = $context->getScheduler()->scheduleRepeatingTask(
			new ClosureTask(function() : void{
				$this->refreshBoards();
			}),
			max(40, (int) ($this->config["board_refresh_ticks"] ?? 200))
		);

		$ambientConfig = (array) ($this->config["ambient_effects"] ?? []);
		if((bool) ($ambientConfig["enabled"] ?? true) && is_array($ambientConfig["cycle"] ?? null) && count((array) $ambientConfig["cycle"]) > 0){
			$this->ambientTask = $context->getScheduler()->scheduleRepeatingTask(
				new ClosureTask(function() : void{
					$this->runAmbientEffect();
				}),
				max(100, (int) ($ambientConfig["interval_ticks"] ?? 1200))
			);
		}

		$context->getLogger()->info((string) ($this->config["messages"]["ready"] ?? "Community layer ready"));
	}

	public function onDisable() : void{
		if($this->boardTask !== null){
			$this->boardTask->cancel();
			$this->boardTask = null;
		}

		if($this->ambientTask !== null){
			$this->ambientTask->cancel();
			$this->ambientTask = null;
		}

		foreach($this->lockedWorlds as $world){
			$world->startTime();
		}
		$this->lockedWorlds = [];

		foreach($this->boards as $board){
			$particle = $board["particle"] ?? null;
			$world = $board["world"] ?? null;
			$position = $board["position"] ?? null;
			if($particle instanceof FloatingTextParticle && $world instanceof World && $position instanceof Vector3){
				$particle->setInvisible();
				$world->addParticle($position, $particle);
			}
		}
		$this->boards = [];

		foreach($this->npcs as $npcData){
			$entity = $npcData["entity"] ?? null;
			if($entity instanceof Villager && !$entity->isClosed()){
				$entity->flagForDespawn();
			}
		}
		$this->npcs = [];
	}

	public function onPlayerJoin(PlayerJoinEvent $event) : void{
		$this->refreshBoards();
		$player = $event->getPlayer();
		$player->sendActionBarMessage(TextFormat::colorize((string) ($this->config["messages"]["join_action_bar"] ?? "&bSpawn hub &7is loaded with boards, NPCs and event FX.")));
	}

	public function onNpcInteract(EntityDamageByEntityEvent $event) : void{
		$player = $event->getDamager();
		if(!$player instanceof Player){
			return;
		}

		$npcData = $this->npcs[$event->getEntity()->getId()] ?? null;
		if($npcData === null){
			return;
		}

		$event->cancel();
		$message = trim((string) ($npcData["message"] ?? ""));
		if($message !== ""){
			$player->sendMessage(TextFormat::colorize($message));
		}

		$title = trim((string) ($npcData["title"] ?? ""));
		$subtitle = trim((string) ($npcData["subtitle_message"] ?? ""));
		if($title !== "" || $subtitle !== ""){
			$player->sendTitle(TextFormat::colorize($title), TextFormat::colorize($subtitle), 5, 35, 10);
		}

		$sound = $this->createSound((string) ($npcData["sound"] ?? "xp"));
		if($sound !== null){
			$player->getWorld()->addSound($player->getPosition(), $sound, [$player]);
		}

		$action = trim((string) ($npcData["action"] ?? ""));
		if($action === "store"){
			$this->getStoreModule()->openStore($player);
		}
	}

	private function spawnNpcs() : void{
		foreach($this->npcs as $npcData){
			$entity = $npcData["entity"] ?? null;
			if($entity instanceof Villager && !$entity->isClosed()){
				$entity->flagForDespawn();
			}
		}
		$this->npcs = [];

		foreach((array) ($this->config["npcs"] ?? []) as $npcConfig){
			if(!is_array($npcConfig)){
				continue;
			}

			$world = $this->resolveWorld((string) ($npcConfig["world"] ?? ""));
			if($world === null){
				$this->getContext()->getLogger()->warning("Community NPC skipped because no world could be resolved");
				continue;
			}

			$position = $this->resolvePosition($npcConfig, $world);
			$npc = new Villager(
				Location::fromObject(
					$position,
					$world,
					(float) ($npcConfig["yaw"] ?? 0.0),
					(float) ($npcConfig["pitch"] ?? 0.0)
				)
			);
			$npc->setProfession(max(0, min(4, (int) ($npcConfig["variant"] ?? Villager::PROFESSION_LIBRARIAN))));
			$npc->setNameTag(TextFormat::colorize((string) ($npcConfig["name"] ?? "&bGuide")));
			$npc->setScoreTag(TextFormat::colorize((string) ($npcConfig["subtitle"] ?? "&7Tap for info")));
			$npc->setNameTagAlwaysVisible();
			$npc->setNameTagVisible();
			$npc->setNoClientPredictions();
			$npc->setSilent();
			$npc->setCanSaveWithChunk(false);
			$npc->spawnToAll();

			$this->npcs[$npc->getId()] = [
				"entity" => $npc,
				"action" => (string) ($npcConfig["action"] ?? ""),
				"message" => (string) ($npcConfig["message"] ?? ""),
				"title" => (string) ($npcConfig["title"] ?? ""),
				"subtitle_message" => (string) ($npcConfig["subtitle_message"] ?? ""),
				"sound" => (string) ($npcConfig["sound"] ?? "xp"),
			];
		}
	}

	private function refreshBoards() : void{
		$nextBoards = [];

		foreach((array) ($this->config["boards"] ?? []) as $boardConfig){
			if(!is_array($boardConfig)){
				continue;
			}

			$world = $this->resolveWorld((string) ($boardConfig["world"] ?? ""));
			if($world === null){
				continue;
			}

			$position = $this->resolvePosition($boardConfig, $world);
			$id = (string) ($boardConfig["id"] ?? count($nextBoards));
			$title = (string) ($boardConfig["title"] ?? "&bCommunity Board");
			$lines = $this->buildBoardLines($boardConfig);
			$particle = $this->boards[$id]["particle"] ?? new FloatingTextParticle("", "");
			$particle->setInvisible(false);
			$particle->setText(TextFormat::colorize(implode("\n", $lines)));
			$particle->setTitle(TextFormat::colorize($title));
			$world->addParticle($position, $particle);

			$nextBoards[$id] = [
				"world" => $world,
				"position" => $position,
				"title" => $title,
				"type" => (string) ($boardConfig["type"] ?? "info"),
				"limit" => (int) ($boardConfig["limit"] ?? 3),
				"particle" => $particle,
				"lines" => $lines,
			];
		}

		foreach($this->boards as $id => $board){
			if(isset($nextBoards[$id])){
				continue;
			}

			$particle = $board["particle"] ?? null;
			$world = $board["world"] ?? null;
			$position = $board["position"] ?? null;
			if($particle instanceof FloatingTextParticle && $world instanceof World && $position instanceof Vector3){
				$particle->setInvisible();
				$world->addParticle($position, $particle);
			}
		}

		$this->boards = $nextBoards;
	}

	/**
	 * @param array<string, mixed> $boardConfig
	 * @return list<string>
	 */
	private function buildBoardLines(array $boardConfig) : array{
		$type = trim((string) ($boardConfig["type"] ?? "info"));
		$limit = max(1, (int) ($boardConfig["limit"] ?? 3));

		return match($type){
			"top_factions" => $this->buildTopFactionLines($limit),
			"top_ranks" => $this->buildTopRankLines($limit),
			default => $this->buildStaticLines((array) ($boardConfig["lines"] ?? [])),
		};
	}

	/**
	 * @return list<string>
	 */
	private function buildTopFactionLines(int $limit) : array{
		$rows = array_slice($this->getFactionModule()->getDatabase()->listFactions(), 0, $limit);
		if($rows === []){
			return ["&7No factions have formed yet."];
		}

		$lines = [];
		foreach($rows as $index => $row){
			$lines[] = "&f#" . ($index + 1) . " &b" . (string) ($row["tag"] ?? $row["name"] ?? "Faction") .
				" &8- &7Credits: &f" . (string) ($row["credits"] ?? 0) .
				" &8| &7Members: &f" . (string) ($row["member_count"] ?? 0);
		}

		return $lines;
	}

	/**
	 * @return list<string>
	 */
	private function buildTopRankLines(int $limit) : array{
		$rows = array_slice($this->getRankModule()->getService()->getTopProfiles($limit), 0, $limit);
		if($rows === []){
			return ["&7No ranked players tracked yet."];
		}

		$lines = [];
		foreach($rows as $index => $row){
			$lines[] = "&f#" . ($index + 1) . " &d" . (string) ($row["last_name"] ?? "Unknown") .
				" &8- &7Points: &f" . (string) ($row["rank_points"] ?? 0) .
				" &8| &7Rank: &f" . (string) ($row["player_rank"] ?? "visitor");
		}

		return $lines;
	}

	/**
	 * @param array<int, mixed> $lines
	 * @return list<string>
	 */
	private function buildStaticLines(array $lines) : array{
		$clean = [];
		foreach($lines as $line){
			if(is_string($line) && trim($line) !== ""){
				$clean[] = $line;
			}
		}

		return $clean === [] ? ["&7Events, boards and FX are online."] : $clean;
	}

	private function runAmbientEffect() : void{
		$ambientConfig = (array) ($this->config["ambient_effects"] ?? []);
		$cycle = (array) ($ambientConfig["cycle"] ?? []);
		if($cycle === []){
			return;
		}

		$effect = $cycle[$this->ambientIndex % count($cycle)] ?? null;
		$this->ambientIndex++;
		if(!is_array($effect)){
			return;
		}

		$world = $this->resolveWorld((string) ($effect["world"] ?? ($ambientConfig["world"] ?? "")));
		if($world === null){
			return;
		}

		$center = $this->resolvePosition($effect, $world);
		$time = (int) ($effect["time"] ?? $world->getTimeOfDay());
		$holdTicks = max(20, (int) ($effect["hold_ticks"] ?? 120));
		$bursts = max(1, (int) ($effect["bursts"] ?? 3));
		$particleType = (string) ($effect["particle"] ?? "enchant");

		$world->setTime($time);
		$world->stopTime();
		$this->lockedWorlds[$world->getFolderName()] = $world;

		foreach($this->getBurstOffsets($bursts) as $offset){
			$burstAt = new Vector3($center->x + $offset[0], $center->y + $offset[1], $center->z + $offset[2]);
			$world->addParticle($burstAt, $this->createParticle($particleType, $effect));
			$sound = $this->createSound((string) ($effect["sound"] ?? "firework"));
			if($sound !== null){
				$world->addSound($burstAt, $sound);
			}
		}

		$message = trim((string) ($effect["message"] ?? ""));
		if($message !== ""){
			foreach($world->getPlayers() as $player){
				$player->sendActionBarMessage(TextFormat::colorize($message));
			}
		}

		$this->getContext()->getScheduler()->scheduleDelayedTask(
			new ClosureTask(function() use ($world) : void{
				$world->startTime();
				unset($this->lockedWorlds[$world->getFolderName()]);
			}),
			$holdTicks
		);
	}

	/**
	 * @return list<array{0: float, 1: float, 2: float}>
	 */
	private function getBurstOffsets(int $bursts) : array{
		$pattern = [
			[0.0, 1.5, 0.0],
			[2.0, 1.0, 2.0],
			[-2.0, 1.0, -2.0],
			[3.5, 1.2, -1.5],
			[-3.5, 1.2, 1.5],
		];

		return array_slice($pattern, 0, min($bursts, count($pattern)));
	}

	/**
	 * @param array<string, mixed> $config
	 */
	private function createParticle(string $name, array $config = []) : Particle{
		$particleName = trim($name);
		$colorConfig = (array) ($config["particle_color"] ?? []);
		$enchantColor = new Color(
			max(0, min(255, (int) ($colorConfig["r"] ?? 130))),
			max(0, min(255, (int) ($colorConfig["g"] ?? 90))),
			max(0, min(255, (int) ($colorConfig["b"] ?? 255))),
			max(0, min(255, (int) ($colorConfig["a"] ?? 255)))
		);

		return match($particleName){
			"flame" => new FlameParticle(),
			"portal" => new PortalParticle(),
			"storm" => new HugeExplodeParticle(),
			"enchant", "instant_enchant" => new InstantEnchantParticle($enchantColor),
			default => new InstantEnchantParticle($enchantColor),
		};
	}

	private function createSound(string $name) : ?Sound{
		return match(trim($name)){
			"bell" => new BellRingSound(),
			"explode" => new ExplodeSound(),
			"firework" => new FireworkLaunchSound(),
			"pop" => new PopSound(),
			"xp" => new XpLevelUpSound(5),
			default => null,
		};
	}

	/**
	 * @param array<string, mixed> $config
	 */
	private function resolvePosition(array $config, World $world) : Vector3{
		$spawn = $world->getSpawnLocation();
		$offset = (array) ($config["offset"] ?? []);

		$x = isset($config["x"]) ? (float) $config["x"] : $spawn->x + (float) ($offset["x"] ?? 0.0);
		$y = isset($config["y"]) ? (float) $config["y"] : $spawn->y + (float) ($offset["y"] ?? 0.0);
		$z = isset($config["z"]) ? (float) $config["z"] : $spawn->z + (float) ($offset["z"] ?? 0.0);

		return new Vector3($x, $y, $z);
	}

	private function resolveWorld(string $name) : ?World{
		$worldManager = $this->getContext()->getServer()->getWorldManager();
		$name = trim($name);
		if($name === ""){
			return $worldManager->getDefaultWorld();
		}

		$world = $worldManager->getWorldByName($name);
		if($world !== null){
			return $world;
		}

		if($worldManager->loadWorld($name)){
			return $worldManager->getWorldByName($name);
		}

		return $worldManager->getDefaultWorld();
	}

	private function getFactionModule() : FactionModule{
		$module = $this->getContext()->getManager()->get("faction");
		if(!$module instanceof FactionModule){
			throw new RuntimeException("Faction module is not available");
		}

		return $module;
	}

	private function getRankModule() : RankModule{
		$module = $this->getContext()->getManager()->get("rank");
		if(!$module instanceof RankModule){
			throw new RuntimeException("Rank module is not available");
		}

		return $module;
	}

	private function getStoreModule() : StoreModule{
		$module = $this->getContext()->getManager()->get("store");
		if(!$module instanceof StoreModule){
			throw new RuntimeException("Store module is not available");
		}

		return $module;
	}
}
