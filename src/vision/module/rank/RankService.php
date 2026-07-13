<?php

declare(strict_types=1);

namespace vision\module\rank;

use InvalidArgumentException;
use pocketmine\player\Player;
use RuntimeException;
use function implode;
use function strtolower;
use function trim;

final class RankService{
	public function __construct(
		private RankDatabaseManager $database,
		private array $config
	){
	}

	public function bootstrap(Player $player) : array{
		return $this->database->upsertProfile(
			$player->getUniqueId()->toString(),
			$player->getName()
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getProfile(Player $player) : array{
		return $this->database->upsertProfile($player->getUniqueId()->toString(), $player->getName());
	}

	public function getPlayerRank(Player $player) : PlayerRank{
		return PlayerRank::fromInput((string) ($this->getProfile($player)["player_rank"] ?? PlayerRank::NEWBIE->value));
	}

	public function getStaffRank(Player $player) : StaffRank{
		return StaffRank::fromInput((string) ($this->getProfile($player)["staff_rank"] ?? StaffRank::NONE->value));
	}

	public function setPlayerRank(Player $target, PlayerRank $rank) : void{
		$this->bootstrap($target);
		$this->database->setPlayerRank($target->getUniqueId()->toString(), $rank);
	}

	public function setStaffRank(Player $target, StaffRank $rank) : void{
		$this->bootstrap($target);
		$this->database->setStaffRank($target->getUniqueId()->toString(), $rank);
	}

	public function formatDisplayName(Player $player) : string{
		$playerRank = $this->getPlayerRank($player);
		$format = (string) ($this->config["display"]["format"] ?? "&8[{rank}&8] {faction} &f{name}");

		return str_replace(
			["{rank}", "{name}", "{faction}"],
			[
				$playerRank->badge(),
				$player->getName(),
				"",
			],
			$format
		);
	}

	public function formatRosterLine(Player $player) : string{
		return "&7• &f" . $player->getName() . " &8| &b" . $this->getPlayerRank($player)->label();
	}

	public function listRankNames() : string{
		return implode(", ", array_map(static fn(PlayerRank $rank) : string => $rank->value, PlayerRank::cases()));
	}

	public function listStaffNames() : string{
		return implode(", ", array_map(static fn(StaffRank $rank) : string => $rank->value, StaffRank::cases()));
	}

	public function getRankPoints(Player $player) : int{
		return (int) ($this->getProfile($player)["rank_points"] ?? 0);
	}

	public function getTotalLogins(Player $player) : int{
		return (int) ($this->getProfile($player)["total_logins"] ?? 0);
	}

	public function addPoints(Player $player, int $amount) : int{
		if($amount <= 0){
			throw new InvalidArgumentException("Points must be positive");
		}
		$this->bootstrap($player);
		return $this->database->addRankPoints($player->getUniqueId()->toString(), $amount);
	}

	public function autoPromote(Player $player) : PlayerRank{
		$current = $this->getPlayerRank($player);
		$next = PlayerRank::fromPoints($this->getRankPoints($player));
		if($next->power() > $current->power()){
			$this->setPlayerRank($player, $next);
			return $next;
		}

		return $current;
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function getTopProfiles(int $limit = 10) : array{
		return $this->database->listTopByPoints($limit);
	}

	public function requirePlayerRank(string $input) : PlayerRank{
		$rank = PlayerRank::tryFrom(strtolower(trim($input)));
		if($rank === null){
			throw new InvalidArgumentException("Unknown player rank '{$input}'");
		}

		return $rank;
	}

	public function requireStaffRank(string $input) : StaffRank{
		$rank = StaffRank::tryFrom(strtolower(trim($input)));
		if($rank === null){
			throw new InvalidArgumentException("Unknown staff rank '{$input}'");
		}

		return $rank;
	}

	public function getSummaryLine(Player $player) : string{
		return $this->formatDisplayName($player) . " &8| &b" . $this->getPlayerRank($player)->label() . " &8| &7Points: &f" . $this->getRankPoints($player);
	}

	public function ensureOnlineProfile(Player $player) : void{
		$this->bootstrap($player);
	}

	public function registerLogin(Player $player) : void{
		$this->bootstrap($player);
		$this->database->markLogin($player->getUniqueId()->toString());
		$this->autoPromote($player);
	}

	public function requiresStaffPermission() : string{
		return "vision.rank.manage";
	}

	public function canManageStaffRank(Player $actor) : bool{
		return $this->getStaffRank($actor)->power() >= StaffRank::ADMIN->power();
	}
}
