<?php

declare(strict_types=1);

namespace vision\command;

use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use vision\module\crate\CrateModule;
use function array_shift;
use function count;
use function implode;
use function is_array;
use function is_numeric;
use function is_string;
use function max;
use function str_replace;
use function strtolower;
use function trim;

final class CrateCommand extends Command{
	public function __construct(
		private CrateModule $module,
		private array $config
	){
		$labels = $this->config["labels"] ?? [];
		parent::__construct(
			(string) ($labels["name"] ?? "crate"),
			(string) ($this->config["messages"]["description"] ?? "Browse lootboxes, space chests, and monthly crates"),
			(string) ($this->config["messages"]["usage"] ?? "/crate <list|show|help> [section] [id]")
		);
		$this->setPermission("vision.crate.use");
		$this->setAliases((array) ($labels["aliases"] ?? ["crates", "lootbox", "spacechest", "monthlycrate"]));
	}

	public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
		$subcommand = strtolower((string) (count($args) > 0 ? array_shift($args) : "help"));

		match($subcommand){
			"list" => $this->handleList($sender, $args),
			"show", "view", "info" => $this->handleShow($sender, $args),
			"open", "menu", "chest" => $this->handleOpen($sender, $args),
			"edit" => $this->handleEdit($sender, $args),
			"item", "giveitem" => $this->handleItem($sender, $args),
			"give" => $this->handleGive($sender, $args),
			default => $this->sendHelp($sender),
		};
	}

	private function handleList(CommandSender $sender, array $args) : void{
		$section = $this->module->normalizeSection((string) ($args[0] ?? "monthly_crates"));
		$ids = $this->module->getEntryIds($section);
		$messages = $this->config["messages"] ?? [];

		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m-----------------------------")));
		$sender->sendMessage(TextFormat::colorize(str_replace("{section}", $this->sectionLabel($section), (string) ($messages["list_title"] ?? "&b&l{section}"))));
		if($ids === []){
			$sender->sendMessage(TextFormat::colorize((string) ($messages["list_empty"] ?? "&7No entries are configured for that section.")));
		}else{
			foreach($ids as $id){
				$sender->sendMessage(TextFormat::colorize(str_replace("{id}", $id, (string) ($messages["list_line"] ?? "&7• &f{id}"))));
			}
		}
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m-----------------------------")));
	}

	private function handleShow(CommandSender $sender, array $args) : void{
		$messages = $this->config["messages"] ?? [];
		$resolved = $this->resolveEntryFromArgs($args);
		if($resolved === null){
			$sender->sendMessage(TextFormat::colorize((string) ($messages["show_usage"] ?? "&cUsage: /crate show <id> OR /crate show <section> <id>")));
			return;
		}
		$section = $resolved["section"];
		$id = $resolved["id"];
		$entry = $resolved["entry"];
		if($entry === null){
			$sender->sendMessage(TextFormat::colorize(str_replace("{id}", $id, (string) ($messages["unknown_entry"] ?? "&cUnknown crate entry id: {id}"))));
			return;
		}

		$this->sendEntry($sender, $section, $id, $entry);
		if($sender instanceof Player){
			$this->module->openEntryInventory($sender, $section, $id, $entry);
		}
	}

	private function handleOpen(CommandSender $sender, array $args) : void{
		$messages = $this->config["messages"] ?? [];
		if(!$sender instanceof Player){
			$sender->sendMessage(TextFormat::colorize((string) ($messages["player_only"] ?? "&cOnly players can open crate inventories.")));
			return;
		}

		$resolved = $this->resolveEntryFromArgs($args);
		if($resolved === null){
			$sender->sendMessage(TextFormat::colorize((string) ($messages["show_usage"] ?? "&cUsage: /crate show <id> OR /crate show <section> <id>")));
			return;
		}

		$section = $resolved["section"];
		$id = $resolved["id"];
		$entry = $resolved["entry"];
		if($entry === null){
			$sender->sendMessage(TextFormat::colorize(str_replace("{id}", $id, (string) ($messages["unknown_entry"] ?? "&cUnknown crate entry id: {id}"))));
			return;
		}

		$this->module->openEntryInventory($sender, $section, $id, $entry);
	}

	private function handleItem(CommandSender $sender, array $args) : void{
		$messages = $this->config["messages"] ?? [];
		if(!$sender instanceof Player){
			$sender->sendMessage(TextFormat::colorize((string) ($messages["player_only"] ?? "&cOnly players can open crate inventories.")));
			return;
		}

		$resolved = $this->resolveEntryFromArgs($args);
		if($resolved === null){
			$sender->sendMessage(TextFormat::colorize((string) ($messages["item_usage"] ?? "&cUsage: /crate item <id> [amount] OR /crate item <section> <id> [amount]")));
			return;
		}

		$tail = $resolved["tail"];
		$entry = $resolved["entry"];
		if($entry === null){
			$sender->sendMessage(TextFormat::colorize(str_replace("{id}", $resolved["id"], (string) ($messages["unknown_entry"] ?? "&cUnknown crate entry id: {id}"))));
			return;
		}
		$amount = isset($tail[0]) && is_numeric($tail[0]) ? (int) $tail[0] : 1;
		if($amount < 1){
			$sender->sendMessage(TextFormat::colorize((string) ($messages["amount_positive"] ?? "&cAmount must be at least 1.")));
			return;
		}
		$given = $this->module->giveCrateItem($sender, $resolved["section"], $resolved["id"], $amount);
		$sender->sendMessage(TextFormat::colorize(str_replace(
			["{amount}", "{id}"],
			[(string) $given, $resolved["id"]],
			(string) ($messages["item_given_self"] ?? "&aReceived {amount}x crate item &f{id}&a. Left-click it to open.")
		)));
	}

	private function handleEdit(CommandSender $sender, array $args) : void{
		$messages = $this->config["messages"] ?? [];
		if(!$sender instanceof Player){
			$sender->sendMessage(TextFormat::colorize((string) ($messages["player_only"] ?? "&cOnly players can open crate inventories.")));
			return;
		}
		if(!$sender->hasPermission("vision.crate.admin")){
			$sender->sendMessage(TextFormat::colorize((string) ($messages["admin_only"] ?? "&cYou do not have permission to edit crate items.")));
			return;
		}

		$resolved = $this->resolveEntryFromArgs($args);
		if($resolved === null){
			$sender->sendMessage(TextFormat::colorize((string) ($messages["edit_usage"] ?? "&cUsage: /crate edit <id> OR /crate edit <section> <id>")));
			return;
		}
		$entry = $resolved["entry"];
		if($entry === null){
			$sender->sendMessage(TextFormat::colorize(str_replace("{id}", $resolved["id"], (string) ($messages["unknown_entry"] ?? "&cUnknown crate entry id: {id}"))));
			return;
		}

		$this->module->openEditInventory($sender, $resolved["section"], $resolved["id"], $entry);
	}

	private function handleGive(CommandSender $sender, array $args) : void{
		$messages = $this->config["messages"] ?? [];
		if(!$sender->hasPermission("vision.crate.admin")){
			$sender->sendMessage(TextFormat::colorize((string) ($messages["admin_only"] ?? "&cYou do not have permission to give crate items.")));
			return;
		}

		$targetName = (string) ($args[0] ?? "");
		if($targetName === ""){
			$sender->sendMessage(TextFormat::colorize((string) ($messages["give_usage"] ?? "&cUsage: /crate give <player> <id> [amount] OR /crate give <player> <section> <id> [amount]")));
			return;
		}

		$target = $sender->getServer()->getPlayerExact($targetName);
		if(!$target instanceof Player){
			$sender->sendMessage(TextFormat::colorize((string) ($messages["target_offline"] ?? "&cThat player must be online.")));
			return;
		}

		$resolved = $this->resolveEntryFromArgs(array_slice($args, 1));
		if($resolved === null){
			$sender->sendMessage(TextFormat::colorize((string) ($messages["give_usage"] ?? "&cUsage: /crate give <player> <id> [amount] OR /crate give <player> <section> <id> [amount]")));
			return;
		}

		$tail = $resolved["tail"];
		$entry = $resolved["entry"];
		if($entry === null){
			$sender->sendMessage(TextFormat::colorize(str_replace("{id}", $resolved["id"], (string) ($messages["unknown_entry"] ?? "&cUnknown crate entry id: {id}"))));
			return;
		}
		$amount = isset($tail[0]) && is_numeric($tail[0]) ? (int) $tail[0] : 1;
		if($amount < 1){
			$sender->sendMessage(TextFormat::colorize((string) ($messages["amount_positive"] ?? "&cAmount must be at least 1.")));
			return;
		}
		$given = $this->module->giveCrateItem($target, $resolved["section"], $resolved["id"], $amount);
		$sender->sendMessage(TextFormat::colorize(str_replace(
			["{amount}", "{id}", "{player}"],
			[(string) $given, $resolved["id"], $target->getName()],
			(string) ($messages["item_given_sender"] ?? "&aGave {amount}x crate item &f{id}&a to &f{player}&a.")
		)));
		$target->sendMessage(TextFormat::colorize(str_replace(
			["{amount}", "{id}", "{player}"],
			[(string) $given, $resolved["id"], $sender->getName()],
			(string) ($messages["item_given_target"] ?? "&bYou received {amount}x crate item &f{id}&b from &f{player}&b. Left-click to open.")
		)));
	}

	/**
	 * @param array<string, mixed> $entry
	 */
	private function sendEntry(CommandSender $sender, string $section, string $id, array $entry) : void{
		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m-----------------------------")));
		$sender->sendMessage(TextFormat::colorize((string) ($entry["display"] ?? "&b&lCrate Entry")));
		$sender->sendMessage(TextFormat::colorize("&7ID: &f{$id}"));
		$sender->sendMessage(TextFormat::colorize("&7Category: &f" . $this->sectionLabel($section)));

		$description = trim((string) ($entry["description"] ?? ""));
		if($description !== ""){
			$sender->sendMessage(TextFormat::colorize("&7" . $description));
		}

		$guaranteedItems = max(0, (int) ($entry["guaranteed_total_items"] ?? 0));
		if($guaranteedItems > 0){
			$sender->sendMessage(TextFormat::colorize("&7Guaranteed total items: &f" . (string) $guaranteedItems));
		}

		$unlock = $entry["unlock"] ?? null;
		if(is_array($unlock)){
			$latest = trim((string) ($unlock["latest"] ?? ""));
			$legacy = trim((string) ($unlock["legacy"] ?? ""));
			if($latest !== ""){
				$sender->sendMessage(TextFormat::colorize("&7Latest crate source: &f" . $latest));
			}
			if($legacy !== ""){
				$sender->sendMessage(TextFormat::colorize("&7Previous-year crates: &f" . $legacy));
			}
		}

		$this->sendStringList($sender, (array) ($entry["admin_items"] ?? []), "&b&lADMIN ITEMS");
		$this->sendStringList($sender, (array) ($entry["cosmetic_items"] ?? []), "&e&lCOSMETIC ITEMS");
		$this->sendStringList($sender, (array) ($entry["treasure_items"] ?? []), "&6&lTREASURE ITEMS");
		$this->sendStringList($sender, (array) ($entry["bonus_items"] ?? []), "&b&lBONUS ITEMS");

		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m-----------------------------")));
	}

	/**
	 * @param array<int, mixed> $items
	 */
	private function sendStringList(CommandSender $sender, array $items, string $heading) : void{
		$lines = [];
		foreach($items as $item){
			if(!is_string($item)){
				continue;
			}

			$item = trim($item);
			if($item !== ""){
				$lines[] = $item;
			}
		}

		if($lines === []){
			return;
		}

		$sender->sendMessage(TextFormat::colorize($heading));
		foreach($lines as $line){
			$sender->sendMessage(TextFormat::colorize("&7* &f" . $line));
		}
	}

	private function sendHelp(CommandSender $sender) : void{
		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m-----------------------------")));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["help_title"] ?? "&b&lCrate Commands")));
		foreach((array) ($this->config["help_lines"] ?? ["&7/crate list [section]", "&7/crate show <id>", "&7/crate show <section> <id>", "&7/crate open <id>", "&7/crate item <id> [amount]", "&7/crate give <player> <id> [amount]", "&7/crate edit <id>"]) as $line){
			$sender->sendMessage(TextFormat::colorize((string) $line));
		}
		foreach($this->module->getSections() as $section){
			$ids = $this->module->getEntryIds($section);
			$sender->sendMessage(TextFormat::colorize(str_replace(
				["{section}", "{ids}"],
				[$this->sectionLabel($section), $ids === [] ? "-" : implode(", ", $ids)],
				(string) ($messages["section_summary"] ?? "&7{section}: &f{ids}")
			)));
		}
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m-----------------------------")));
	}

	private function sectionLabel(string $section) : string{
		return match($section){
			"lootboxes" => "Lootboxes",
			"space_chests" => "Space Chests",
			"monthly_crates" => "Monthly Crates",
			default => "Monthly Crates",
		};
	}

	/**
	 * @param array<int, string> $args
	 * @return array{section: string, id: string, entry: array<string, mixed>|null, tail: array<int, string>}|null
	 */
	private function resolveEntryFromArgs(array $args) : ?array{
		if($args === []){
			return null;
		}

		if(count($args) >= 2){
			$first = (string) $args[0];
			if($this->module->isSectionAlias($first)){
				$section = $this->module->normalizeSection($first);
				$id = strtolower(trim((string) $args[1]));
				return [
					"section" => $section,
					"id" => $id,
					"entry" => $this->module->getEntry($section, $id),
					"tail" => array_slice($args, 2),
				];
			}
		}

		$id = strtolower(trim((string) $args[0]));
		$match = $this->module->findEntryById($id);
		if($match !== null){
			return [
				"section" => (string) $match["section"],
				"id" => $id,
				"entry" => $match["entry"],
				"tail" => array_slice($args, 1),
			];
		}

		return [
			"section" => "monthly_crates",
			"id" => $id,
			"entry" => null,
			"tail" => array_slice($args, 1),
		];
	}
}
