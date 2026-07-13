<?php

declare(strict_types=1);

namespace vision\command;

use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use RuntimeException;
use vision\module\store\StoreModule;

final class StoreCommand extends Command{
	public function __construct(
		private StoreModule $module,
		private array $config
	){
		$labels = $this->config["labels"] ?? [];
		parent::__construct(
			(string) ($labels["name"] ?? "store"),
			(string) ($this->config["messages"]["description"] ?? "Open the supply store"),
			(string) ($this->config["messages"]["usage"] ?? "/store")
		);
		$this->setPermission("vision.store.use");
		$this->setAliases((array) ($labels["aliases"] ?? ["fstore", "supplystore"]));
	}

	public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
		if(!$sender instanceof Player){
			$sender->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["player_only"] ?? "&cOnly players can use the store.")));
			return;
		}

		try{
			$this->module->openStore($sender);
		}catch(RuntimeException $e){
			$sender->sendMessage(TextFormat::colorize("&c" . $e->getMessage()));
		}
	}
}
