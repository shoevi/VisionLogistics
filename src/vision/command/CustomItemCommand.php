<?php

declare(strict_types=1);

namespace vision\command;

use InvalidArgumentException;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use RuntimeException;
use vision\module\customitem\CustomItemModule;
use function array_shift;
use function count;
use function implode;
use function is_numeric;
use function strtolower;

final class CustomItemCommand extends Command{
	public function __construct(
		private CustomItemModule $module,
		private array $config
	){
		$labels = $this->config["labels"] ?? [];
		parent::__construct(
			(string) ($labels["name"] ?? "citem"),
			(string) ($this->config["messages"]["description"] ?? "Manage custom items"),
			(string) ($this->config["messages"]["usage"] ?? "/citem help")
		);
		$this->setPermission("vision.customitem.use");
		$this->setAliases((array) ($labels["aliases"] ?? ["customitem", "vitem"]));
	}

	public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
		$subcommand = strtolower((string) (count($args) > 0 ? array_shift($args) : "help"));
		try{
			match($subcommand){
				"list" => $this->handleList($sender),
				"give" => $this->handleGive($sender, $args),
				"all" => $this->handleGiveAll($sender, $args),
				"giveall", "allitems" => $this->handleGiveAllItems($sender, $args),
				default => $this->sendHelp($sender),
			};
		}catch(InvalidArgumentException|RuntimeException $e){
			$sender->sendMessage(TextFormat::colorize("&c" . $e->getMessage()));
		}
	}

	private function handleList(CommandSender $sender) : void{
		$ids = $this->module->getItemIds();
		if($ids === []){
			throw new RuntimeException((string) ($this->config["messages"]["list_empty"] ?? "No custom items are configured"));
		}

		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m-----------------------------")));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["list_title"] ?? "&d&lCustom Items")));
		foreach($ids as $id){
			$sender->sendMessage(TextFormat::colorize(str_replace("{id}", $id, (string) ($messages["list_line"] ?? "&7• &f{id}"))));
		}
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m-----------------------------")));
	}

	private function handleGive(CommandSender $sender, array $args) : void{
		if(!$sender->hasPermission("vision.customitem.admin")){
			throw new RuntimeException((string) ($this->config["messages"]["admin_only"] ?? "You do not have permission to give custom items"));
		}

		$targetName = (string) ($args[0] ?? "");
		$itemId = (string) ($args[1] ?? "");
		$amount = isset($args[2]) && is_numeric($args[2]) ? (int) $args[2] : 1;
		if($targetName === "" || $itemId === ""){
			throw new InvalidArgumentException((string) ($this->config["messages"]["give_usage"] ?? "Usage: /citem give <player> <id> [amount]"));
		}

		$target = $sender->getServer()->getPlayerExact($targetName);
		if(!$target instanceof Player){
			throw new RuntimeException((string) ($this->config["messages"]["target_offline"] ?? "That player must be online"));
		}

		$given = $this->module->giveCustomItem($target, $itemId, $amount);
		$sender->sendMessage(TextFormat::colorize(str_replace(
			["{amount}", "{id}", "{player}"],
			[(string) $given, strtolower($itemId), $target->getName()],
			(string) ($this->config["messages"]["given_sender"] ?? "&aGave {amount}x {id} to {player}.")
		)));
		$target->sendMessage(TextFormat::colorize(str_replace(
			["{amount}", "{id}", "{player}"],
			[(string) $given, strtolower($itemId), $sender->getName()],
			(string) ($this->config["messages"]["given_target"] ?? "&dYou received {amount}x {id} from {player}.")
		)));
	}

	private function handleGiveAll(CommandSender $sender, array $args) : void{
		if(!$sender->hasPermission("vision.customitem.admin")){
			throw new RuntimeException((string) ($this->config["messages"]["admin_only"] ?? "You do not have permission to give custom items"));
		}

		$itemId = (string) ($args[0] ?? "");
		$amount = isset($args[1]) && is_numeric($args[1]) ? (int) $args[1] : 1;
		if($itemId === ""){
			throw new InvalidArgumentException((string) ($this->config["messages"]["all_usage"] ?? "Usage: /citem all <id> [amount]"));
		}

		$online = $sender->getServer()->getOnlinePlayers();
		if($online === []){
			throw new RuntimeException((string) ($this->config["messages"]["no_online_players"] ?? "No players are currently online"));
		}

		foreach($online as $player){
			$this->module->giveCustomItem($player, $itemId, $amount);
			$player->sendMessage(TextFormat::colorize(str_replace(
				["{amount}", "{id}", "{player}"],
				[(string) $amount, strtolower($itemId), $sender->getName()],
				(string) ($this->config["messages"]["given_target"] ?? "&dYou received {amount}x {id} from {player}.")
			)));
		}

		$sender->sendMessage(TextFormat::colorize(str_replace(
			["{count}", "{amount}", "{id}"],
			[(string) count($online), (string) $amount, strtolower($itemId)],
			(string) ($this->config["messages"]["given_all"] ?? "&aGave {amount}x {id} to {count} online players.")
		)));
	}

	private function handleGiveAllItems(CommandSender $sender, array $args) : void{
		if(!$sender->hasPermission("vision.customitem.admin")){
			throw new RuntimeException((string) ($this->config["messages"]["admin_only"] ?? "You do not have permission to give custom items"));
		}

		$targetName = (string) ($args[0] ?? "");
		$amount = isset($args[1]) && is_numeric($args[1]) ? (int) $args[1] : 1;
		if($targetName === ""){
			throw new InvalidArgumentException((string) ($this->config["messages"]["giveall_usage"] ?? "Usage: /citem giveall <player> [amount]"));
		}

		$target = $sender->getServer()->getPlayerExact($targetName);
		if(!$target instanceof Player){
			throw new RuntimeException((string) ($this->config["messages"]["target_offline"] ?? "That player must be online"));
		}

		foreach($this->module->getItemIds() as $itemId){
			$this->module->giveCustomItem($target, $itemId, $amount);
		}

		$sender->sendMessage(TextFormat::colorize(str_replace(
			["{player}", "{items}", "{amount}"],
			[$target->getName(), (string) count($this->module->getItemIds()), (string) $amount],
			(string) ($this->config["messages"]["given_all_items_sender"] ?? "&aGave all custom items to {player} (&f{items}&a types, {amount}x each).")
		)));
		$target->sendMessage(TextFormat::colorize(str_replace(
			["{player}", "{items}", "{amount}"],
			[$sender->getName(), (string) count($this->module->getItemIds()), (string) $amount],
			(string) ($this->config["messages"]["given_all_items_target"] ?? "&dYou received all custom items from {player} (&f{items}&d types, {amount}x each).")
		)));
	}

	private function sendHelp(CommandSender $sender) : void{
		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m-----------------------------")));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["help_title"] ?? "&d&lCustom Item Commands")));
		foreach((array) ($this->config["help_lines"] ?? ["&7/citem list", "&7/citem give <player> <id> [amount]", "&7/citem all <id> [amount]", "&7/citem giveall <player> [amount]"]) as $line){
			$sender->sendMessage(TextFormat::colorize((string) $line));
		}
		$sender->sendMessage(TextFormat::colorize(str_replace("{ids}", implode(", ", $this->module->getItemIds()), (string) ($messages["help_ids"] ?? "&7Item IDs: &f{ids}"))));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m-----------------------------")));
	}
}
