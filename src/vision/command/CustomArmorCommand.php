<?php

declare(strict_types=1);

namespace vision\command;

use InvalidArgumentException;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use RuntimeException;
use vision\module\customarmor\CustomArmorModule;
use function array_shift;
use function count;
use function implode;
use function strtolower;

final class CustomArmorCommand extends Command{
	public function __construct(
		private CustomArmorModule $module,
		private array $config
	){
		$labels = $this->config["labels"] ?? [];
		parent::__construct(
			(string) ($labels["name"] ?? "carmor"),
			(string) ($this->config["messages"]["description"] ?? "Manage custom armor"),
			(string) ($this->config["messages"]["usage"] ?? "/carmor help")
		);
		$this->setPermission("vision.customarmor.use");
		$this->setAliases((array) ($labels["aliases"] ?? ["customarmor", "varmor"]));
	}

	public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
		$subcommand = strtolower((string) (count($args) > 0 ? array_shift($args) : "help"));
		try{
			match($subcommand){
				"list" => $this->handleList($sender),
				"give" => $this->handleGive($sender, $args),
				"giveall", "allsets" => $this->handleGiveAllSets($sender, $args),
				"godset" => $this->handleGodSet($sender, $args),
				"heroic" => $this->handleHeroic($sender, $args),
				default => $this->sendHelp($sender),
			};
		}catch(InvalidArgumentException|RuntimeException $e){
			$sender->sendMessage(TextFormat::colorize("&c" . $e->getMessage()));
		}
	}

	private function handleList(CommandSender $sender) : void{
		$setIds = $this->module->getSetIds();
		if($setIds === []){
			throw new RuntimeException((string) ($this->config["messages"]["list_empty"] ?? "No custom armor sets are configured"));
		}

		$sender->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["divider"] ?? "&8&m-----------------------------")));
		$sender->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["list_title"] ?? "&b&lCustom Armor Sets")));
		foreach($setIds as $setId){
			$sender->sendMessage(TextFormat::colorize(str_replace("{id}", $setId, (string) ($this->config["messages"]["list_line"] ?? "&7• &f{id}"))));
		}
		$sender->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["divider"] ?? "&8&m-----------------------------")));
	}

	private function handleGive(CommandSender $sender, array $args) : void{
		if(!$sender->hasPermission("vision.customarmor.admin")){
			throw new RuntimeException((string) ($this->config["messages"]["admin_only"] ?? "You do not have permission to give custom armor"));
		}

		$targetName = (string) ($args[0] ?? "");
		$setId = (string) ($args[1] ?? "");
		if($targetName === "" || $setId === ""){
			throw new InvalidArgumentException((string) ($this->config["messages"]["give_usage"] ?? "Usage: /carmor give <player> <set>"));
		}

		$target = $sender->getServer()->getPlayerExact($targetName);
		if(!$target instanceof Player){
			throw new RuntimeException((string) ($this->config["messages"]["target_offline"] ?? "That player must be online"));
		}

		$pieces = $this->module->giveSet($target, $setId);
		$sender->sendMessage(TextFormat::colorize($this->module->message("given_sender", [
			"{player}" => $target->getName(),
			"{set}" => strtolower($setId),
			"{pieces}" => (string) $pieces,
		], "&aGave {set} armor to {player} ({pieces} pieces).")));
		$target->sendMessage(TextFormat::colorize($this->module->message("given_target", [
			"{player}" => $sender->getName(),
			"{set}" => strtolower($setId),
			"{pieces}" => (string) $pieces,
		], "&bYou received the {set} armor set from {player} ({pieces} pieces).")));
	}

	private function handleGiveAllSets(CommandSender $sender, array $args) : void{
		if(!$sender->hasPermission("vision.customarmor.admin")){
			throw new RuntimeException((string) ($this->config["messages"]["admin_only"] ?? "You do not have permission to give custom armor"));
		}

		$targetName = (string) ($args[0] ?? "");
		if($targetName === ""){
			throw new InvalidArgumentException((string) ($this->config["messages"]["giveall_usage"] ?? "Usage: /carmor giveall <player>"));
		}

		$target = $sender->getServer()->getPlayerExact($targetName);
		if(!$target instanceof Player){
			throw new RuntimeException((string) ($this->config["messages"]["target_offline"] ?? "That player must be online"));
		}

		$setIds = $this->module->getSetIds();
		$totalPieces = 0;
		foreach($setIds as $setId){
			$totalPieces += $this->module->giveSet($target, $setId);
		}

		$sender->sendMessage(TextFormat::colorize($this->module->message("given_all_sender", [
			"{player}" => $target->getName(),
			"{sets}" => (string) count($setIds),
			"{pieces}" => (string) $totalPieces,
		], "&aGave all armor sets to {player} ({sets} sets, {pieces} pieces).")));
		$target->sendMessage(TextFormat::colorize($this->module->message("given_all_target", [
			"{player}" => $sender->getName(),
			"{sets}" => (string) count($setIds),
			"{pieces}" => (string) $totalPieces,
		], "&bYou received all armor sets from {player} ({sets} sets, {pieces} pieces).")));
	}

	private function handleGodSet(CommandSender $sender, array $args) : void{
		if(!$sender->hasPermission("vision.customarmor.admin")){
			throw new RuntimeException((string) ($this->config["messages"]["admin_only"] ?? "You do not have permission to give custom armor"));
		}

		$targetName = (string) ($args[0] ?? "");
		$setId = (string) ($args[1] ?? "heroic");
		if($targetName === ""){
			throw new InvalidArgumentException((string) ($this->config["messages"]["godset_usage"] ?? "Usage: /carmor godset <player> [set]"));
		}

		$target = $sender->getServer()->getPlayerExact($targetName);
		if(!$target instanceof Player){
			throw new RuntimeException((string) ($this->config["messages"]["target_offline"] ?? "That player must be online"));
		}

		$pieces = $this->module->giveGodSet($target, $setId);
		$sender->sendMessage(TextFormat::colorize($this->module->message("godset_sender", [
			"{player}" => $target->getName(),
			"{set}" => strtolower($setId),
			"{items}" => (string) $pieces,
		], "&aGave god {set} armor + sword to {player} ({items} items).")));
		$target->sendMessage(TextFormat::colorize($this->module->message("godset_target", [
			"{player}" => $sender->getName(),
			"{set}" => strtolower($setId),
			"{items}" => (string) $pieces,
		], "&bYou received a god {set} set + sword from {player} ({items} items).")));
	}

	private function handleHeroic(CommandSender $sender, array $args) : void{
		if(!$sender->hasPermission("vision.customarmor.admin")){
			throw new RuntimeException((string) ($this->config["messages"]["admin_only"] ?? "You do not have permission to give custom armor"));
		}

		$targetName = (string) ($args[0] ?? "");
		if($targetName === ""){
			throw new InvalidArgumentException((string) ($this->config["messages"]["heroic_usage"] ?? "Usage: /carmor heroic <player>"));
		}

		$target = $sender->getServer()->getPlayerExact($targetName);
		if(!$target instanceof Player){
			throw new RuntimeException((string) ($this->config["messages"]["target_offline"] ?? "That player must be online"));
		}

		$pieces = $this->module->giveHeroicSet($target);
		$sender->sendMessage(TextFormat::colorize($this->module->message("heroic_sender", [
			"{player}" => $target->getName(),
			"{items}" => (string) $pieces,
		], "&aGave the heroic armor set + sword to {player} ({items} items).")));
		$target->sendMessage(TextFormat::colorize($this->module->message("heroic_target", [
			"{player}" => $sender->getName(),
			"{items}" => (string) $pieces,
		], "&bYou received the heroic armor set + sword from {player} ({items} items).")));
	}

	private function sendHelp(CommandSender $sender) : void{
		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m-----------------------------")));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["help_title"] ?? "&b&lCustom Armor Commands")));
		foreach((array) ($this->config["help_lines"] ?? ["&7/carmor list", "&7/carmor give <player> <set>", "&7/carmor giveall <player>", "&7/carmor godset <player> [set]", "&7/carmor heroic <player>"]) as $line){
			$sender->sendMessage(TextFormat::colorize((string) $line));
		}
		$sender->sendMessage(TextFormat::colorize(str_replace("{sets}", implode(", ", $this->module->getSetIds()), (string) ($messages["help_sets"] ?? "&7Set IDs: &f{sets}"))));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m-----------------------------")));
	}
}
