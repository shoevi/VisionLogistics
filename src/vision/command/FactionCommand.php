<?php

declare(strict_types=1);

namespace vision\command;

use InvalidArgumentException;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use RuntimeException;
use vision\module\faction\FactionModule;
use vision\module\faction\FactionRank;
use function implode;
use function array_shift;
use function count;
use function is_numeric;
use function strtolower;
use function trim;

final class FactionCommand extends Command{
	public function __construct(
		private FactionModule $module,
		private array $config
	){
		$labels = $this->config["labels"] ?? [];
		parent::__construct(
			(string) ($labels["name"] ?? "faction"),
			(string) ($this->config["messages"]["description"] ?? "Manage factions"),
			(string) ($this->config["messages"]["usage"] ?? "/faction help")
		);
		$this->setPermission("vision.faction.use");
		$this->setAliases((array) ($labels["aliases"] ?? ["f"]));
	}

	public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
		$subcommand = strtolower((string) (count($args) > 0 ? array_shift($args) : "help"));
		try{
			match($subcommand){
				"create" => $this->handleCreate($sender, $args),
				"info" => $this->handleInfo($sender, $args),
				"list" => $this->handleList($sender),
				"home" => $this->handleHome($sender),
				"sethome" => $this->handleSetHome($sender),
				"invite" => $this->handleInvite($sender, $args),
				"invites" => $this->handleInvites($sender),
				"join" => $this->handleJoin($sender, $args),
				"leave" => $this->handleLeave($sender),
				"kick" => $this->handleKick($sender, $args),
				"transfer" => $this->handleTransfer($sender, $args),
				"disband" => $this->handleDisband($sender),
				"rank" => $this->handleRank($sender, $args),
				"motd" => $this->handleMotd($sender, $args),
				"credit", "credits" => $this->handleCredits($sender, $args),
				default => $this->sendHelp($sender),
			};
		}catch(InvalidArgumentException|RuntimeException $e){
			$sender->sendMessage(TextFormat::colorize("&c" . $e->getMessage()));
		}
	}

	private function handleCreate(CommandSender $sender, array $args) : void{
		$sender = $this->requirePlayer($sender);
		$name = $args[0] ?? "";
		$tag = $args[1] ?? null;
		$faction = $this->module->getService()->createFaction($sender, (string) $name, $tag === null ? null : (string) $tag);
		$this->module->refreshPlayerDisplay($sender);
		$sender->sendMessage(TextFormat::colorize(str_replace(["{name}", "{tag}"], [$faction["name"], $faction["tag"]], (string) ($this->config["messages"]["created"] ?? "&aFaction created: &f{name} &8[&b{tag}&8]"))));
	}

	private function handleInfo(CommandSender $sender, array $args) : void{
		$faction = null;
		if(isset($args[0]) && $args[0] !== ""){
			$faction = $this->module->getService()->getFactionByName($args[0]);
		}elseif($sender instanceof Player){
			$faction = $this->module->getService()->getFactionForPlayer($sender);
		}

		if($faction === null){
			throw new RuntimeException((string) ($this->config["messages"]["not_found"] ?? "Faction not found"));
		}

		$members = $this->module->getService()->listMembers((int) $faction["id"]);
		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
		$sender->sendMessage(TextFormat::colorize(str_replace(["{name}", "{tag}"], [$faction["name"], $faction["tag"]], (string) ($messages["info_title"] ?? "&b&l{name} &7[{tag}]"))));
		$sender->sendMessage(TextFormat::colorize(str_replace("{owner}", $faction["owner_name"], (string) ($messages["info_owner"] ?? "&7Owner: &f{owner}"))));
		$sender->sendMessage(TextFormat::colorize(str_replace("{count}", (string) count($members), (string) ($messages["info_members"] ?? "&7Members: &f{count}"))));
		$sender->sendMessage(TextFormat::colorize(str_replace("{credits}", (string) $faction["credits"], (string) ($messages["info_credits"] ?? "&7Credits: &f{credits}"))));
		$sender->sendMessage(TextFormat::colorize(str_replace("{motd}", (string) ($faction["motd"] ?? ""), (string) ($messages["info_motd"] ?? "&7MOTD: &f{motd}"))));
		$memberList = [];
		foreach($members as $member){
			$rank = FactionRank::tryFromInput((string) $member["rank"]);
			$marker = $rank !== null ? $this->module->getService()->getFactionMarker($rank) : "?";
			$memberList[] = (string) $member["player_name"] . " " . $marker;
		}
		$sender->sendMessage(TextFormat::colorize(str_replace("{members}", implode(", ", $memberList), (string) ($messages["info_member_list"] ?? "&7Roster: &f{members}"))));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
	}

	private function handleList(CommandSender $sender) : void{
		$factions = $this->module->getService()->listFactions();
		if($factions === []){
			throw new RuntimeException((string) ($this->config["messages"]["empty"] ?? "No factions exist yet"));
		}

		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["list_title"] ?? "&b&lFactions")));
		foreach($factions as $faction){
			$sender->sendMessage(TextFormat::colorize(str_replace(
				["{name}", "{tag}", "{credits}", "{members}"],
				[$faction["name"], $faction["tag"], (string) $faction["credits"], (string) ($faction["member_count"] ?? "0")],
				(string) ($messages["list_line"] ?? "&7• &f{name} &8[&b{tag}&8] &7Credits: &f{credits} &8| &7Members: &f{members}")
			)));
		}
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
	}

	private function handleHome(CommandSender $sender) : void{
		$sender = $this->requirePlayer($sender);
		$this->module->teleportFactionHome($sender);
		$sender->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["home_teleported"] ?? "&aTeleported to your faction home")));
	}

	private function handleSetHome(CommandSender $sender) : void{
		$sender = $this->requirePlayer($sender);
		$this->module->setFactionHome($sender);
		$sender->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["home_saved"] ?? "&aSaved your faction home")));
	}

	private function handleInvite(CommandSender $sender, array $args) : void{
		$actor = $this->requirePlayer($sender);
		$target = $this->requireTarget($sender, (string) ($args[0] ?? ""));
		$this->module->getService()->invitePlayer($actor, $target);
		$faction = $this->module->getService()->getFactionForPlayer($actor);
		$actor->sendMessage(TextFormat::colorize(str_replace("{player}", $target->getName(), (string) ($this->config["messages"]["invite_sent"] ?? "&aInvited &f{player}&a to your faction"))));
		$target->sendMessage(TextFormat::colorize(str_replace("{faction}", (string) ($faction["name"] ?? ""), (string) ($this->config["messages"]["invite_received"] ?? "&7You were invited to &b{faction}&7. Use &f/f join {faction}&7 to accept"))));
	}

	private function handleInvites(CommandSender $sender) : void{
		$player = $this->requirePlayer($sender);
		$invites = $this->module->getService()->listInvitesForPlayer($player);
		if($invites === []){
			throw new RuntimeException((string) ($this->config["messages"]["invites_empty"] ?? "You do not have any active invites"));
		}

		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["invites_title"] ?? "&b&lYour Faction Invites")));
		foreach($invites as $invite){
			$sender->sendMessage(TextFormat::colorize(str_replace(
				["{name}", "{tag}", "{inviter}"],
				[(string) $invite["faction_name"], (string) $invite["faction_tag"], (string) $invite["inviter_name"]],
				(string) ($messages["invites_line"] ?? "&7• &f{name} &8[&b{tag}&8] &7by &f{inviter}")
			)));
		}
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
	}

	private function handleJoin(CommandSender $sender, array $args) : void{
		$player = $this->requirePlayer($sender);
		$factionName = (string) ($args[0] ?? "");
		if($factionName === ""){
			throw new InvalidArgumentException((string) ($this->config["messages"]["join_usage"] ?? "Usage: /faction join <name>"));
		}

		$faction = $this->module->getService()->joinFactionByName($player, $factionName);
		$this->module->refreshPlayerDisplay($player);
		$player->sendMessage(TextFormat::colorize(str_replace("{name}", (string) $faction["name"], (string) ($this->config["messages"]["joined"] ?? "&aJoined faction &f{name}"))));
	}

	private function handleLeave(CommandSender $sender) : void{
		$player = $this->requirePlayer($sender);
		$this->module->getService()->leaveFaction($player);
		$this->module->refreshPlayerDisplay($player);
		$player->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["left"] ?? "&eYou left your faction")));
	}

	private function handleKick(CommandSender $sender, array $args) : void{
		$actor = $this->requirePlayer($sender);
		$target = $this->requireTarget($sender, (string) ($args[0] ?? ""));
		$this->module->getService()->kickMember($actor, $target);
		$this->module->refreshPlayerDisplay($target);
		$actor->sendMessage(TextFormat::colorize(str_replace("{player}", $target->getName(), (string) ($this->config["messages"]["kicked"] ?? "&cKicked &f{player}&c from your faction"))));
		$target->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["kicked_target"] ?? "&cYou were kicked from your faction")));
	}

	private function handleTransfer(CommandSender $sender, array $args) : void{
		$owner = $this->requirePlayer($sender);
		$target = $this->requireTarget($sender, (string) ($args[0] ?? ""));
		$this->module->getService()->transferOwnership($owner, $target);
		$this->module->refreshPlayerDisplay($owner);
		$this->module->refreshPlayerDisplay($target);
		$owner->sendMessage(TextFormat::colorize(str_replace("{player}", $target->getName(), (string) ($this->config["messages"]["transfer_done"] ?? "&aTransferred ownership to &f{player}"))));
	}

	private function handleDisband(CommandSender $sender) : void{
		$actor = $this->requirePlayer($sender);
		$members = $this->module->getService()->disbandFaction($actor);
		foreach($members as $member){
			$online = $sender->getServer()->getPlayerExact((string) $member["player_name"]);
			if($online instanceof Player){
				$this->module->refreshPlayerDisplay($online);
				$online->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["disband_broadcast"] ?? "&cYour faction has been disbanded")));
			}
		}
		$actor->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["disbanded"] ?? "&cFaction disbanded")));
	}

	private function handleRank(CommandSender $sender, array $args) : void{
		$sender = $this->requirePlayer($sender);
		$action = strtolower((string) ($args[0] ?? ""));
		$target = $this->requireTarget($sender, (string) ($args[1] ?? ""));
		if($action === ""){
			throw new InvalidArgumentException((string) ($this->config["messages"]["rank_usage"] ?? "Usage: /faction rank <promote|demote|set> <player> [rank]"));
		}

		$newRank = match($action){
			"promote" => $this->module->getService()->promoteMember($sender, $target),
			"demote" => $this->module->getService()->demoteMember($sender, $target),
			"set" => $this->module->getService()->setMemberRankExplicit($sender, $target, FactionRank::tryFromInput((string) ($args[2] ?? "")) ?? throw new InvalidArgumentException("Unknown faction rank")),
			default => throw new InvalidArgumentException((string) ($this->config["messages"]["rank_usage"] ?? "Usage: /faction rank <promote|demote|set> <player> [rank]")),
		};

		$this->module->refreshPlayerDisplay($target);
		$sender->sendMessage(TextFormat::colorize(str_replace(["{player}", "{rank}"], [$target->getName(), $newRank->label()], (string) ($this->config["messages"]["rank_updated"] ?? "&aUpdated &f{player}&a to &b{rank}"))));
		$target->sendMessage(TextFormat::colorize(str_replace("{rank}", $newRank->label(), (string) ($this->config["messages"]["rank_target"] ?? "&7Your faction rank is now &b{rank}"))));
	}

	private function handleMotd(CommandSender $sender, array $args) : void{
		$player = $this->requirePlayer($sender);
		if($args === []){
			$faction = $this->module->getService()->requireMemberFaction($player);
			$sender->sendMessage(TextFormat::colorize(str_replace("{motd}", (string) ($faction["motd"] ?? ""), (string) ($this->config["messages"]["motd_view"] ?? "&7Faction MOTD: &f{motd}"))));
			return;
		}

		$motd = trim(implode(" ", $args));
		$this->module->getService()->setFactionMotd($player, $motd);
		$sender->sendMessage(TextFormat::colorize(str_replace("{motd}", $motd, (string) ($this->config["messages"]["motd_set"] ?? "&aFaction MOTD updated: &f{motd}"))));
	}

	private function handleCredits(CommandSender $sender, array $args) : void{
		$action = strtolower((string) ($args[0] ?? ""));
		$factionName = (string) ($args[1] ?? "");
		$amount = (string) ($args[2] ?? "0");
		if($action === "" || $factionName === ""){
			throw new InvalidArgumentException((string) ($this->config["messages"]["credits_usage"] ?? "Usage: /faction credits <view|add|set> <faction> [amount]"));
		}

		$faction = $this->module->getService()->getFactionByName($factionName);
		if($faction === null){
			throw new RuntimeException((string) ($this->config["messages"]["not_found"] ?? "Faction not found"));
		}

		if($action === "view"){
			$sender->sendMessage(TextFormat::colorize(str_replace(["{name}", "{credits}"], [$faction["name"], (string) $faction["credits"]], (string) ($this->config["messages"]["credits_view"] ?? "&b{name} &7credits: &f{credits}"))));
			return;
		}

		if(!$sender->hasPermission("vision.faction.admin")){
			throw new RuntimeException((string) ($this->config["messages"]["credits_denied"] ?? "You do not have permission to edit faction credits"));
		}

		if(!is_numeric($amount)){
			throw new InvalidArgumentException((string) ($this->config["messages"]["amount_numeric"] ?? "Amount must be a number"));
		}

		$amountInt = (int) $amount;
		if($amountInt < 0){
			throw new InvalidArgumentException((string) ($this->config["messages"]["amount_positive"] ?? "Amount must be positive"));
		}

		$newBalance = match($action){
			"add" => $this->module->getService()->addFactionCredits((int) $faction["id"], $amountInt),
			"set" => $this->module->getService()->setFactionCredits((int) $faction["id"], $amountInt),
			default => throw new InvalidArgumentException((string) ($this->config["messages"]["credits_usage"] ?? "Usage: /faction credits <view|add|set> <faction> [amount]")),
		};

		$sender->sendMessage(TextFormat::colorize(str_replace(["{name}", "{credits}"], [$faction["name"], (string) $newBalance], (string) ($this->config["messages"]["credits_updated"] ?? "&aUpdated &f{name}&a credits to &b{credits}"))));
	}

	private function sendHelp(CommandSender $sender) : void{
		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["help_title"] ?? "&b&lFaction Commands")));
		foreach((array) ($this->config["help_lines"] ?? ["&7/faction create <name> [tag]", "&7/faction info [name]", "&7/faction list", "&7/faction invite <player>", "&7/faction invites", "&7/faction join <name>", "&7/faction leave", "&7/faction home", "&7/faction sethome", "&7/faction rank <promote|demote|set> <player> [rank]", "&7/faction kick <player>", "&7/faction transfer <player>", "&7/faction disband", "&7/faction motd [text]", "&7/faction credits <view|add|set> <faction> [amount]"]) as $line){
			$sender->sendMessage(TextFormat::colorize((string) $line));
		}
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
	}

	private function requirePlayer(CommandSender $sender) : Player{
		if(!$sender instanceof Player){
			throw new RuntimeException((string) ($this->config["messages"]["player_only"] ?? "Only players can use this command"));
		}

		return $sender;
	}

	private function requireTarget(CommandSender $sender, string $name) : Player{
		if($name === ""){
			throw new InvalidArgumentException((string) ($this->config["messages"]["target_required"] ?? "You must provide a player name"));
		}

		$target = $sender->getServer()->getPlayerExact($name);
		if($target === null){
			throw new RuntimeException("That player must be online");
		}

		return $target;
	}
}
