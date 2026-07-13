<?php

declare(strict_types=1);

namespace vision\command;

use InvalidArgumentException;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use RuntimeException;
use vision\module\regions\RegionsModule;
use function array_shift;
use function count;
use function in_array;
use function strtolower;

final class RegionCommand extends Command{
	public function __construct(
		private RegionsModule $module,
		private array $config
	){
		$labels = $this->config["labels"] ?? [];
		parent::__construct(
			(string) ($labels["name"] ?? "region"),
			(string) ($this->config["messages"]["description"] ?? "Manage protected regions"),
			(string) ($this->config["messages"]["usage"] ?? "/region help")
		);
		$this->setPermission("vision.regions.use");
		$this->setAliases((array) ($labels["aliases"] ?? ["regions", "rg"]));
	}

	public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
		$subcommand = strtolower((string) (count($args) > 0 ? array_shift($args) : "help"));
		try{
			match($subcommand){
				"pos1" => $this->handlePos1($sender),
				"pos2" => $this->handlePos2($sender),
				"create" => $this->handleCreate($sender, $args),
				"flag" => $this->handleFlag($sender, $args),
				"delete", "remove" => $this->handleDelete($sender, $args),
				"info" => $this->handleInfo($sender, $args),
				"list" => $this->handleList($sender),
				default => $this->sendHelp($sender),
			};
		}catch(InvalidArgumentException|RuntimeException $e){
			$sender->sendMessage(TextFormat::colorize("&c" . $e->getMessage()));
		}
	}

	private function handlePos1(CommandSender $sender) : void{
		$this->requireAdmin($sender);
		if(!$sender instanceof Player){
			throw new RuntimeException((string) ($this->config["messages"]["player_only"] ?? "Only players can set region positions."));
		}

		$this->module->setSelectionPos1($sender, $sender->getPosition());
		$sender->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["pos1_set"] ?? "&aPosition 1 set.")));
	}

	private function handlePos2(CommandSender $sender) : void{
		$this->requireAdmin($sender);
		if(!$sender instanceof Player){
			throw new RuntimeException((string) ($this->config["messages"]["player_only"] ?? "Only players can set region positions."));
		}

		$this->module->setSelectionPos2($sender, $sender->getPosition());
		$sender->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["pos2_set"] ?? "&aPosition 2 set.")));
	}

	private function handleCreate(CommandSender $sender, array $args) : void{
		$this->requireAdmin($sender);
		if(!$sender instanceof Player){
			throw new RuntimeException((string) ($this->config["messages"]["player_only"] ?? "Only players can create regions from a selection."));
		}

		$name = (string) ($args[0] ?? "");
		if($name === ""){
			throw new InvalidArgumentException((string) ($this->config["messages"]["create_usage"] ?? "Usage: /region create <name> [priority]"));
		}
		$priority = isset($args[1]) && is_numeric($args[1]) ? (int) $args[1] : 0;
		$region = $this->module->createRegionFromSelection($sender, $name, $priority);
		$sender->sendMessage(TextFormat::colorize(str_replace(
			["{name}", "{priority}"],
			[(string) $region["name"], (string) $region["priority"]],
			(string) ($this->config["messages"]["region_created"] ?? "&aCreated region {name} with priority {priority}.")
		)));
	}

	private function handleFlag(CommandSender $sender, array $args) : void{
		$this->requireAdmin($sender);
		$name = (string) ($args[0] ?? "");
		$flag = (string) ($args[1] ?? "");
		$valueRaw = strtolower((string) ($args[2] ?? ""));
		if($name === "" || $flag === "" || $valueRaw === ""){
			throw new InvalidArgumentException((string) ($this->config["messages"]["flag_usage"] ?? "Usage: /region flag <name> <pvp|build|edit> <allow|deny>"));
		}

		$allowValues = ["allow", "on", "true", "yes", "1"];
		$denyValues = ["deny", "off", "false", "no", "0"];
		if(!in_array($valueRaw, $allowValues, true) && !in_array($valueRaw, $denyValues, true)){
			throw new InvalidArgumentException((string) ($this->config["messages"]["flag_usage"] ?? "Usage: /region flag <name> <pvp|build|edit> <allow|deny>"));
		}

		$value = in_array($valueRaw, $allowValues, true);
		$region = $this->module->setRegionFlag($name, $flag, $value);
		$sender->sendMessage(TextFormat::colorize(str_replace(
			["{name}", "{flag}", "{value}"],
			[(string) $region["name"], strtolower($flag), $value ? "allow" : "deny"],
			(string) ($this->config["messages"]["flag_updated"] ?? "&aUpdated {name}: {flag} => {value}.")
		)));
	}

	private function handleDelete(CommandSender $sender, array $args) : void{
		$this->requireAdmin($sender);
		$name = (string) ($args[0] ?? "");
		if($name === ""){
			throw new InvalidArgumentException((string) ($this->config["messages"]["delete_usage"] ?? "Usage: /region delete <name>"));
		}

		$this->module->deleteRegion($name);
		$sender->sendMessage(TextFormat::colorize(str_replace("{name}", $name, (string) ($this->config["messages"]["region_deleted"] ?? "&aDeleted region {name}."))));
	}

	private function handleInfo(CommandSender $sender, array $args) : void{
		$region = null;
		$name = (string) ($args[0] ?? "");
		if($name !== ""){
			$region = $this->module->getRegionByName($name);
		}elseif($sender instanceof Player){
			$region = $this->module->getTopRegionAt($sender->getPosition());
		}

		if($region === null){
			throw new RuntimeException((string) ($this->config["messages"]["region_missing"] ?? "That region does not exist."));
		}

		$messages = $this->config["messages"] ?? [];
		$flags = (array) ($region["flags"] ?? []);
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
		$sender->sendMessage(TextFormat::colorize(str_replace("{name}", (string) $region["name"], (string) ($messages["info_title"] ?? "&b&lRegion: &f{name}"))));
		$sender->sendMessage(TextFormat::colorize(str_replace("{world}", (string) $region["world"], (string) ($messages["info_world"] ?? "&7World: &f{world}"))));
		$sender->sendMessage(TextFormat::colorize(str_replace(
			["{min_x}", "{min_y}", "{min_z}", "{max_x}", "{max_y}", "{max_z}"],
			[(string) $region["min_x"], (string) $region["min_y"], (string) $region["min_z"], (string) $region["max_x"], (string) $region["max_y"], (string) $region["max_z"]],
			(string) ($messages["info_bounds"] ?? "&7Bounds: &f({min_x}, {min_y}, {min_z}) -> ({max_x}, {max_y}, {max_z})")
		)));
		$sender->sendMessage(TextFormat::colorize(str_replace("{priority}", (string) $region["priority"], (string) ($messages["info_priority"] ?? "&7Priority: &f{priority}"))));
		$sender->sendMessage(TextFormat::colorize(str_replace(
			["{pvp}", "{build}", "{edit}"],
			[
				((bool) ($flags["pvp"] ?? true)) ? "allow" : "deny",
				((bool) ($flags["build"] ?? true)) ? "allow" : "deny",
				((bool) ($flags["edit"] ?? true)) ? "allow" : "deny",
			],
			(string) ($messages["info_flags"] ?? "&7Flags: &fpvp={pvp} build={build} edit={edit}")
		)));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
	}

	private function handleList(CommandSender $sender) : void{
		$regions = $this->module->listRegions();
		if($regions === []){
			throw new RuntimeException((string) ($this->config["messages"]["list_empty"] ?? "No regions have been created."));
		}

		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["list_title"] ?? "&b&lRegions")));
		foreach($regions as $region){
			$sender->sendMessage(TextFormat::colorize(str_replace(
				["{name}", "{world}", "{priority}"],
				[(string) $region["name"], (string) $region["world"], (string) $region["priority"]],
				(string) ($messages["list_line"] ?? "&7• &f{name} &8(&7{world}&8) &7priority=&f{priority}")
			)));
		}
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
	}

	private function sendHelp(CommandSender $sender) : void{
		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["help_title"] ?? "&b&lRegion Commands")));
		foreach((array) ($this->config["help_lines"] ?? ["&7/region pos1", "&7/region pos2", "&7/region create <name> [priority]", "&7/region flag <name> <pvp|build|edit> <allow|deny>", "&7/region delete <name>", "&7/region info [name]", "&7/region list"]) as $line){
			$sender->sendMessage(TextFormat::colorize((string) $line));
		}
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
	}

	private function requireAdmin(CommandSender $sender) : void{
		if(!$sender->hasPermission("vision.regions.admin")){
			throw new RuntimeException((string) ($this->config["messages"]["admin_only"] ?? "You do not have permission to manage regions."));
		}
	}
}
