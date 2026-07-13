<?php

declare(strict_types=1);

namespace vision\command;

use InvalidArgumentException;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use RuntimeException;
use vision\module\claim\ClaimModule;
use function array_shift;
use function count;
use function floor;
use function is_numeric;
use function strtolower;

final class ClaimCommand extends Command{
	public function __construct(
		private ClaimModule $module,
		private array $config
	){
		$labels = $this->config["labels"] ?? [];
		parent::__construct(
			(string) ($labels["name"] ?? "claim"),
			(string) ($this->config["messages"]["description"] ?? "Manage faction claims"),
			(string) ($this->config["messages"]["usage"] ?? "/claim help")
		);
		$this->setPermission("vision.claim.use");
		$this->setAliases((array) ($labels["aliases"] ?? ["land"]));
	}

	public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
		$subcommand = strtolower((string) (count($args) > 0 ? array_shift($args) : "help"));
		try{
			match($subcommand){
				"claim" => $this->handleClaim($sender),
				"unclaim" => $this->handleUnclaim($sender),
				"info" => $this->handleInfo($sender, $args),
				"list" => $this->handleList($sender, $args),
				"map" => $this->handleMap($sender, $args),
				default => $this->sendHelp($sender),
			};
		}catch(InvalidArgumentException|RuntimeException $e){
			$sender->sendMessage(TextFormat::colorize("&c" . $e->getMessage()));
		}
	}

	private function handleClaim(CommandSender $sender) : void{
		if(!$sender instanceof Player){
			throw new RuntimeException((string) ($this->config["messages"]["player_only"] ?? "Only players can claim land"));
		}

		$this->module->claimCurrentChunk($sender);
		$sender->sendMessage(TextFormat::colorize($this->message("claimed", ["{world}" => $sender->getWorld()->getFolderName(), "{chunk_x}" => (string) (int) floor($sender->getPosition()->getX() / 16), "{chunk_z}" => (string) (int) floor($sender->getPosition()->getZ() / 16)])));
	}

	private function handleUnclaim(CommandSender $sender) : void{
		if(!$sender instanceof Player){
			throw new RuntimeException((string) ($this->config["messages"]["player_only"] ?? "Only players can unclaim land"));
		}

		$position = $sender->getPosition();
		$worldName = $position->getWorld()->getFolderName();
		$chunkX = (int) floor($position->getX() / 16);
		$chunkZ = (int) floor($position->getZ() / 16);
		if($this->module->getClaimAt($worldName, $chunkX, $chunkZ) === null){
			throw new RuntimeException((string) ($this->config["messages"]["not_claimed"] ?? "That chunk is not claimed"));
		}

		$this->module->unclaimCurrentChunk($sender);
		$sender->sendMessage(TextFormat::colorize($this->message("unclaimed", ["{world}" => $worldName, "{chunk_x}" => (string) $chunkX, "{chunk_z}" => (string) $chunkZ])));
	}

	private function handleInfo(CommandSender $sender, array $args) : void{
		[$worldName, $chunkX, $chunkZ] = $this->resolveChunk($sender, $args);
		$claim = $this->module->getClaimAt($worldName, $chunkX, $chunkZ);
		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
		if($claim === null){
			$sender->sendMessage(TextFormat::colorize($this->message("info_empty", ["{world}" => $worldName, "{chunk_x}" => (string) $chunkX, "{chunk_z}" => (string) $chunkZ])));
		}else{
			$faction = $this->module->getFactionAt($worldName, $chunkX, $chunkZ);
			$sender->sendMessage(TextFormat::colorize($this->message("info_title", ["{world}" => $worldName, "{chunk_x}" => (string) $chunkX, "{chunk_z}" => (string) $chunkZ])));
			$sender->sendMessage(TextFormat::colorize($this->message("info_faction", ["{name}" => (string) ($faction["name"] ?? "Unknown"), "{tag}" => (string) ($faction["tag"] ?? "---")])));
			$sender->sendMessage(TextFormat::colorize($this->message("info_owner", ["{player}" => (string) $claim["claimed_by_name"]])));
		}
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
	}

	private function handleList(CommandSender $sender, array $args) : void{
		$faction = null;
		if(isset($args[0]) && $args[0] !== ""){
			$faction = $this->module->getFactionModule()->getService()->getFactionByName((string) $args[0]);
		}elseif($sender instanceof Player){
			$faction = $this->module->getFactionModule()->getService()->getFactionForPlayer($sender);
		}

		if($faction === null){
			throw new RuntimeException((string) ($this->config["messages"]["not_in_faction"] ?? "You must be in a faction to list claims"));
		}

		$claims = $this->module->listClaimsForFaction((int) $faction["id"]);
		if($claims === []){
			throw new RuntimeException((string) ($this->config["messages"]["no_claims"] ?? "This faction does not own any claims"));
		}

		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
		$sender->sendMessage(TextFormat::colorize($this->message("list_title", ["{name}" => (string) $faction["name"], "{tag}" => (string) $faction["tag"]], "&b&l{name} &7[{tag}] Claims")));
		foreach($claims as $claim){
			$sender->sendMessage(TextFormat::colorize($this->message("list_line", [
				"{world}" => (string) $claim["world_name"],
				"{chunk_x}" => (string) $claim["chunk_x"],
				"{chunk_z}" => (string) $claim["chunk_z"],
			], "&7• &f{world} &8(&b{chunk_x}&7, &b{chunk_z}&8)")));
		}
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
	}

	private function handleMap(CommandSender $sender, array $args) : void{
		if(!$sender instanceof Player){
			throw new RuntimeException((string) ($this->config["messages"]["player_only"] ?? "Only players can view a claim map"));
		}

		$radius = isset($args[0]) && is_numeric($args[0]) ? (int) $args[0] : 3;
		if($radius < 1 || $radius > 6){
			throw new InvalidArgumentException((string) ($this->config["messages"]["radius_invalid"] ?? "Radius must be between 1 and 6"));
		}

		$position = $sender->getPosition();
		$worldName = $position->getWorld()->getFolderName();
		$centerX = (int) floor($position->getX() / 16);
		$centerZ = (int) floor($position->getZ() / 16);
		$faction = $this->module->getFactionModule()->getService()->getFactionForPlayer($sender);
		$factionId = $faction !== null ? (int) $faction["id"] : 0;

		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
		$sender->sendMessage(TextFormat::colorize($this->message("map_title", ["{world}" => $worldName, "{radius}" => (string) $radius], "&b&lClaim Map &7({world}, r={radius})")));
		for($z = $centerZ - $radius; $z <= $centerZ + $radius; $z++){
			$line = "";
			for($x = $centerX - $radius; $x <= $centerX + $radius; $x++){
				$claim = $this->module->getClaimAt($worldName, $x, $z);
				if($x === $centerX && $z === $centerZ){
					$line .= "&f&l■ ";
					continue;
				}

				if($claim === null){
					$line .= "&7· ";
					continue;
				}

				$line .= ((int) $claim["faction_id"] === $factionId ? "&a█ " : "&c█ ");
			}

			$sender->sendMessage(TextFormat::colorize($line));
		}
		$sender->sendMessage(TextFormat::colorize($this->message("map_legend", [], "&f■&7 you, &a█&7 your faction, &c█&7 enemy, &7·&7 unclaimed")));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
	}

	private function sendHelp(CommandSender $sender) : void{
		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["help_title"] ?? "&b&lVision Claim Commands")));
		foreach((array) ($this->config["help_lines"] ?? ["&7/claim claim", "&7/claim unclaim", "&7/claim info", "&7/claim list", "&7/claim map [radius]"]) as $line){
			$sender->sendMessage(TextFormat::colorize((string) $line));
		}
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
	}

	/**
	 * @return array{0:string,1:int,2:int}
	 */
	private function resolveChunk(CommandSender $sender, array $args) : array{
		if($args === []){
			if(!$sender instanceof Player){
				throw new InvalidArgumentException((string) ($this->config["messages"]["info_usage"] ?? "Usage: /claim info <chunkX> <chunkZ> [world]"));
			}

			$position = $sender->getPosition();
			return [$position->getWorld()->getFolderName(), (int) floor($position->getX() / 16), (int) floor($position->getZ() / 16)];
		}

		if(count($args) < 2){
			throw new InvalidArgumentException((string) ($this->config["messages"]["info_usage"] ?? "Usage: /claim info <chunkX> <chunkZ> [world]"));
		}

		if(!is_numeric($args[0]) || !is_numeric($args[1])){
			throw new InvalidArgumentException((string) ($this->config["messages"]["info_usage"] ?? "Usage: /claim info <chunkX> <chunkZ> [world]"));
		}

		$worldName = (string) ($args[2] ?? ($sender instanceof Player ? $sender->getWorld()->getFolderName() : ""));
		if($worldName === ""){
			throw new InvalidArgumentException((string) ($this->config["messages"]["info_usage"] ?? "Usage: /claim info <chunkX> <chunkZ> [world]"));
		}

		return [$worldName, (int) $args[0], (int) $args[1]];
	}

	private function message(string $key, array $replace = [], ?string $fallback = null) : string{
		$message = (string) ($this->config["messages"][$key] ?? ($fallback ?? ""));
		return str_replace(array_keys($replace), array_values($replace), $message);
	}
}
