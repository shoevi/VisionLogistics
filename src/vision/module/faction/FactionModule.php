<?php

declare(strict_types=1);

namespace vision\module\faction;

use pocketmine\command\Command;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use pocketmine\world\Position;
use vision\module\AbstractModule;
use vision\module\ModuleContext;
use vision\module\rank\RankModule;
use vision\command\FactionCommand;

final class FactionModule extends AbstractModule implements Listener{
	private ?FactionDatabaseManager $database = null;

	private ?FactionService $service = null;

	private ?Command $command = null;

	/**
	 * @var array<string, mixed>
	 */
	private array $config = [];

	protected function boot(ModuleContext $context) : void{
		$this->config = $context->getJsonResource("vision/modules/faction.json");
		$this->database = new FactionDatabaseManager($context);
		$this->service = new FactionService($this->database, $this->config);
		$this->command = new FactionCommand($this, $this->config);
		$this->command->setPermission("vision.faction.use");
		$context->getServer()->getCommandMap()->register("vision", $this->command);
		$context->getLogger()->info((string) ($this->config["messages"]["ready"] ?? "Faction database ready"));
	}

	public function onDisable() : void{
		if($this->command !== null){
			$this->command->unregister($this->getContext()->getServer()->getCommandMap());
			$this->command = null;
		}
	}

	public function onPlayerJoin(PlayerJoinEvent $event) : void{
		$player = $event->getPlayer();
		$this->service?->syncMemberIdentity($player);
		$faction = $this->service?->getFactionForPlayer($player);
		$this->refreshPlayerDisplay($player);
		if($faction === null){
			return;
		}

		$rank = $this->service?->getPlayerRank($player);
		if($rank === null){
			return;
		}

		$player->sendMessage(TextFormat::colorize(str_replace(["{faction}", "{rank}"], [$faction["name"], $rank->label()], (string) ($this->config["messages"]["join_notice"] ?? "&7You are in &b{faction} &7as &f{rank}"))));
		$motd = trim((string) ($faction["motd"] ?? ""));
		if($motd !== ""){
			$player->sendMessage(TextFormat::colorize(str_replace("{motd}", $motd, (string) ($this->config["messages"]["join_motd"] ?? "&7Faction MOTD: &f{motd}"))));
		}
	}

	public function getDatabase() : FactionDatabaseManager{
		return $this->database ?? throw new \LogicException("Faction database is not ready");
	}

	public function getService() : FactionService{
		return $this->service ?? throw new \LogicException("Faction service is not ready");
	}

	public function setFactionHome(Player $player) : void{
		$faction = $this->getService()->getFactionForPlayer($player);
		if($faction === null){
			throw new \RuntimeException((string) ($this->config["messages"]["not_in_faction"] ?? "You are not in a faction"));
		}

		$rank = $this->getService()->getPlayerRank($player);
		if($rank === null || !$rank->canSetHome()){
			throw new \RuntimeException((string) ($this->config["messages"]["home_denied"] ?? "Your rank cannot manage the faction home"));
		}

		$this->getService()->setFactionHome($player, (int) $faction["id"]);
	}

	public function teleportFactionHome(Player $player) : void{
		$faction = $this->getService()->getFactionForPlayer($player);
		if($faction === null){
			throw new \RuntimeException((string) ($this->config["messages"]["not_in_faction"] ?? "You are not in a faction"));
		}

		$home = $this->getService()->getFactionHome((int) $faction["id"]);
		if($home === null){
			throw new \RuntimeException((string) ($this->config["messages"]["home_missing"] ?? "Your faction does not have a home set"));
		}

		$worldName = (string) $home["world_name"];
		$worldManager = $this->getContext()->getServer()->getWorldManager();
		$world = $worldManager->getWorldByName($worldName);
		if($world === null && !$worldManager->loadWorld($worldName)){
			throw new \RuntimeException((string) ($this->config["messages"]["home_world_missing"] ?? "The faction home world is unavailable"));
		}

		$world = $worldManager->getWorldByName($worldName);
		if($world === null){
			throw new \RuntimeException((string) ($this->config["messages"]["home_world_missing"] ?? "The faction home world is unavailable"));
		}

		$player->teleport(
			new Position((float) $home["x"], (float) $home["y"], (float) $home["z"], $world),
			(float) $home["yaw"],
			(float) $home["pitch"]
		);
	}

	public function refreshPlayerDisplay(Player $player) : void{
		$rankModule = $this->getRankModule();
		if($rankModule !== null){
			$rankModule->refreshPlayer($player);
		}
	}

	private function getRankModule() : ?RankModule{
		$module = $this->getContext()->getManager()->get("rank");
		return $module instanceof RankModule ? $module : null;
	}
}
