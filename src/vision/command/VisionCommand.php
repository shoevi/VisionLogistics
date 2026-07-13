<?php

declare(strict_types=1);

namespace vision\command;

use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\utils\TextFormat;
use vision\module\ModuleContext;
use vision\module\status\StatusModule;

final class VisionCommand extends Command{
	public function __construct(
		private ModuleContext $context,
		private array $config
	){
		$labels = $this->config["labels"] ?? [];
		parent::__construct(
			(string) ($labels["name"] ?? "core"),
			(string) ($this->config["messages"]["description"] ?? "Shows module status and server information"),
			(string) ($this->config["messages"]["usage"] ?? "/core [status|modules|reload]")
		);
		$this->setPermission("vision.command.use");
		$this->setAliases((array) ($labels["aliases"] ?? ["server", "modules"]));
	}

	public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
		$subcommand = strtolower((string)($args[0] ?? "status"));

		if($subcommand === "reload"){
			if(!$sender->hasPermission("vision.command.reload")){
				$sender->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["reload_denied"] ?? "&cYou do not have permission to reload the module stack.")));
				return;
			}

			$this->context->getManager()->shutdown();
			$this->context->getManager()->boot();
			$sender->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["reloaded"] ?? "&aModule stack reloaded.")));
			return;
		}

		if($subcommand === "modules"){
			$this->sendModules($sender);
			return;
		}

		$this->sendStatus($sender);
	}

	private function sendStatus(CommandSender $sender) : void{
		$status = $this->getStatusModule();
		$moduleManager = $this->context->getManager();
		$messages = $this->config["messages"] ?? [];

		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m-----------------------------")));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["title"] ?? "&b&lServer &7Module Core")));
		$sender->sendMessage(TextFormat::colorize(str_replace(["{loaded}", "{active}"], [count($moduleManager->getRegisteredIds()), count($moduleManager->getEnabledIds())], (string) ($messages["summary"] ?? "&7Loaded: &f{loaded} &7Active: &f{active}"))));
		if($status !== null){
			$sender->sendMessage(TextFormat::colorize("&7" . $status->getStatusLine()));
		}
		$sender->sendMessage(TextFormat::colorize((string) ($messages["hint"] ?? "&7Use &f/core modules &7for the module list.")));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m-----------------------------")));
	}

	private function sendModules(CommandSender $sender) : void{
		$manager = $this->context->getManager();
		$registered = $manager->getRegisteredIds();
		$enabled = array_flip($manager->getEnabledIds());

		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m-----------------------------")));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["modules_title"] ?? "&b&lRegistered Modules")));
		foreach($registered as $moduleId){
			$isEnabled = isset($enabled[$moduleId]);
			$sender->sendMessage(TextFormat::colorize(
				str_replace(["{state}", "{id}"], [$isEnabled ? "&a" : "&c", $moduleId], (string) ($messages["module_line"] ?? "{state}• &f{id}"))
			));
		}
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m-----------------------------")));
	}

	private function getStatusModule() : ?StatusModule{
		$module = $this->context->getManager()->get("status");
		return $module instanceof StatusModule ? $module : null;
	}
}
