<?php

declare(strict_types=1);

namespace vision\command;

use InvalidArgumentException;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use RuntimeException;
use vision\module\rank\RankModule;
use function count;
use function is_numeric;
use function strtolower;

final class RankCommand extends Command{
	public function __construct(
		private RankModule $module,
		private array $config
	){
		$labels = $this->config["labels"] ?? [];
		parent::__construct(
			(string) ($labels["name"] ?? "rank"),
			(string) ($this->config["messages"]["description"] ?? "View or manage ranks"),
			(string) ($this->config["messages"]["usage"] ?? "/rank help")
		);
		$this->setPermission("vision.rank.use");
		$this->setAliases((array) ($labels["aliases"] ?? ["prank", "ranks"]));
	}

	public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
		$subcommand = strtolower((string) ($args[0] ?? "view"));
		try{
			match($subcommand){
				"view", "me" => $this->handleView($sender, $args),
				"progress" => $this->handleProgress($sender, $args),
				"list" => $this->handleList($sender),
				"top" => $this->handleTop($sender, $args),
				"setplayer" => $this->handleSetPlayer($sender, $args),
				"addpoints" => $this->handleAddPoints($sender, $args),
				"autopromote" => $this->handleAutoPromote($sender, $args),
				default => $this->sendHelp($sender),
			};
		}catch(InvalidArgumentException|RuntimeException $e){
			$sender->sendMessage(TextFormat::colorize("&c" . $e->getMessage()));
		}
	}

	private function handleView(CommandSender $sender, array $args) : void{
		if($sender instanceof Player && !isset($args[1])){
			$target = $sender;
		}elseif(isset($args[1]) && $args[1] !== ""){
			$target = $this->requireTarget($sender, (string) $args[1]);
		}else{
			throw new InvalidArgumentException("Usage: /rank view [player]");
		}

		$service = $this->module->getService();
		$service->ensureOnlineProfile($target);
		$messages = $this->config["messages"] ?? [];

		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["profile_title"] ?? "&b&lRank Profile")));
		$sender->sendMessage(TextFormat::colorize(str_replace("{player}", $target->getName(), (string) ($messages["profile_player"] ?? "&7Player: &f{player}"))));
		$sender->sendMessage(TextFormat::colorize(str_replace("{rank}", $service->getPlayerRank($target)->label(), (string) ($messages["profile_player_rank"] ?? "&7Player Rank: &b{rank}"))));
		$sender->sendMessage(TextFormat::colorize(str_replace("{points}", (string) $service->getRankPoints($target), (string) ($messages["profile_points"] ?? "&7Points: &f{points}"))));
		$sender->sendMessage(TextFormat::colorize(str_replace("{logins}", (string) $service->getTotalLogins($target), (string) ($messages["profile_logins"] ?? "&7Logins: &f{logins}"))));
		$sender->sendMessage(TextFormat::colorize(str_replace("{display}", $target->getDisplayName(), (string) ($messages["profile_display"] ?? "&7Display: {display}"))));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
	}

	private function handleProgress(CommandSender $sender, array $args) : void{
		$target = ($sender instanceof Player && !isset($args[1])) ? $sender : $this->requireTarget($sender, (string) ($args[1] ?? ""));
		$service = $this->module->getService();
		$points = $service->getRankPoints($target);
		$rank = $service->getPlayerRank($target);
		$sender->sendMessage(TextFormat::colorize(str_replace(
			["{player}", "{rank}", "{points}"],
			[$target->getName(), $rank->label(), (string) $points],
			(string) (($this->config["messages"]["progress_line"] ?? "&7{player}: &b{rank} &7({points} pts)"))
		)));
	}

	private function handleList(CommandSender $sender) : void{
		$service = $this->module->getService();
		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["lists_title"] ?? "&b&lRank Lists")));
		$sender->sendMessage(TextFormat::colorize(str_replace("{ranks}", $service->listRankNames(), (string) ($messages["player_ranks"] ?? "&7Player ranks: &f{ranks}"))));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
	}

	private function handleTop(CommandSender $sender, array $args) : void{
		$limit = isset($args[1]) && is_numeric($args[1]) ? (int) $args[1] : 10;
		$limit = max(1, min(20, $limit));
		$top = $this->module->getService()->getTopProfiles($limit);
		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["top_title"] ?? "&b&lTop Rank Points")));
		$position = 1;
		foreach($top as $profile){
			$sender->sendMessage(TextFormat::colorize(str_replace(
				["{pos}", "{player}", "{rank}", "{points}"],
				[(string) $position, (string) $profile["last_name"], (string) $profile["player_rank"], (string) $profile["rank_points"]],
				(string) ($messages["top_line"] ?? "&7#{pos} &f{player} &8- &b{rank} &8(&f{points}&8)")
			)));
			$position++;
		}
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
	}

	private function handleSetPlayer(CommandSender $sender, array $args) : void{
		$this->requireManagePermission($sender);
		$target = $this->requireTarget($sender, (string) ($args[1] ?? ""));
		$rank = $this->module->getService()->requirePlayerRank((string) ($args[2] ?? ""));

		$this->module->getService()->setPlayerRank($target, $rank);
		$this->module->refreshPlayer($target);

		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize(str_replace(["{player}", "{rank}"], [$target->getName(), $rank->label()], (string) ($messages["player_set"] ?? "&aSet &f{player}&a player rank to &b{rank}"))));
		$target->sendMessage(TextFormat::colorize(str_replace("{rank}", $rank->label(), (string) ($messages["player_target"] ?? "&7Your player rank is now &b{rank}"))));
	}

	private function handleAddPoints(CommandSender $sender, array $args) : void{
		$this->requireManagePermission($sender);
		$target = $this->requireTarget($sender, (string) ($args[1] ?? ""));
		$amountRaw = (string) ($args[2] ?? "");
		if(!is_numeric($amountRaw) || (int) $amountRaw <= 0){
			throw new InvalidArgumentException((string) ($this->config["messages"]["points_usage"] ?? "Usage: /rank addpoints <player> <amount>"));
		}

		$newPoints = $this->module->getService()->addPoints($target, (int) $amountRaw);
		$newRank = $this->module->getService()->autoPromote($target);
		$this->module->refreshPlayer($target);

		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize(str_replace(["{player}", "{points}", "{rank}"], [$target->getName(), (string) $newPoints, $newRank->label()], (string) ($messages["points_added"] ?? "&aAdded points to &f{player}&a. Total: &f{points} &8| &7Rank: &b{rank}"))));
	}

	private function handleAutoPromote(CommandSender $sender, array $args) : void{
		$this->requireManagePermission($sender);
		$target = $this->requireTarget($sender, (string) ($args[1] ?? ""));
		$rank = $this->module->getService()->autoPromote($target);
		$this->module->refreshPlayer($target);
		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize(str_replace(["{player}", "{rank}"], [$target->getName(), $rank->label()], (string) ($messages["autopromote_done"] ?? "&aAuto-promoted &f{player}&a to &b{rank}"))));
	}

	private function sendHelp(CommandSender $sender) : void{
		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["help_title"] ?? "&b&lRank Commands")));
		foreach((array) ($this->config["help_lines"] ?? ["&7/rank view [player]", "&7/rank progress [player]", "&7/rank list", "&7/rank top [limit]", "&7/rank setplayer <player> <newbie|member|skilled|elite|master|legend|champion|mythic>", "&7/rank addpoints <player> <amount>", "&7/rank autopromote <player>"]) as $line){
			$sender->sendMessage(TextFormat::colorize((string) $line));
		}
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m--------------------------------")));
	}

	private function requireTarget(CommandSender $sender, string $name) : Player{
		$target = $sender->getServer()->getPlayerExact($name);
		if($target === null){
			throw new RuntimeException("That player must be online");
		}

		return $target;
	}

	private function requireManagePermission(CommandSender $sender) : void{
		if(!$sender->hasPermission($this->module->getService()->requiresStaffPermission()) && $sender instanceof Player){
			throw new RuntimeException("You do not have permission to manage ranks");
		}
	}
}
