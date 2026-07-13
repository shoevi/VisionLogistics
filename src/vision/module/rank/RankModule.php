<?php

declare(strict_types=1);

namespace vision\module\rank;

use pocketmine\command\Command;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use vision\module\AbstractModule;
use vision\module\ModuleContext;
use vision\module\faction\FactionModule;
use vision\command\RankCommand;

final class RankModule extends AbstractModule implements Listener{
	private ?RankDatabaseManager $database = null;

	private ?RankService $service = null;

	private ?Command $command = null;

	/**
	 * @var array<string, mixed>
	 */
	private array $config = [];

	protected function boot(ModuleContext $context) : void{
		$this->config = $context->getJsonResource("vision/modules/rank.json");
		$this->database = new RankDatabaseManager($context);
		$this->service = new RankService($this->database, $this->config);
		$this->command = new RankCommand($this, $this->config);
		$this->command->setPermission("vision.rank.use");
		$context->getServer()->getCommandMap()->register("vision", $this->command);
		$context->getLogger()->info((string) ($this->config["messages"]["ready"] ?? "Rank system ready"));
	}

	public function onDisable() : void{
		if($this->command !== null){
			$this->command->unregister($this->getContext()->getServer()->getCommandMap());
			$this->command = null;
		}
	}

	/**
	 * @priority HIGHEST
	 */
	public function onPlayerJoin(PlayerJoinEvent $event) : void{
		$player = $event->getPlayer();
		$this->service?->registerLogin($player);
		$this->refreshPlayer($player);
	}

	public function refreshPlayer(Player $player) : void{
		$this->service?->ensureOnlineProfile($player);
		if($this->service !== null){
			$factionBadge = $this->getFactionBadge($player);
			$player->setDisplayName(TextFormat::colorize(str_replace("{faction}", $factionBadge, $this->service->formatDisplayName($player))));
		}
	}

	private function getFactionBadge(Player $player) : string{
		$module = $this->getContext()->getManager()->get("faction");
		if(!$module instanceof FactionModule){
			return "";
		}

		return $module->getService()->getFactionDisplayToken($player);
	}

	public function getDatabase() : RankDatabaseManager{
		return $this->database ?? throw new \LogicException("Rank database is not ready");
	}

	public function getService() : RankService{
		return $this->service ?? throw new \LogicException("Rank service is not ready");
	}
}
