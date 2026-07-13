<?php

declare(strict_types=1);

namespace vision\module\rank;

use PDO;
use RuntimeException;
use vision\module\ModuleContext;
use function DIRECTORY_SEPARATOR;
use function is_dir;
use function mkdir;
use function rtrim;
use function strtolower;
use function time;

final class RankDatabaseManager{
	private PDO $pdo;

	public function __construct(ModuleContext $context){
		$dataFolder = rtrim($context->getDataFolder(), "\\/") . DIRECTORY_SEPARATOR . "data";
		if(!is_dir($dataFolder) && !mkdir($dataFolder, 0777, true) && !is_dir($dataFolder)){
			throw new RuntimeException("Unable to create Vision data directory");
		}

		$this->pdo = new PDO("sqlite:" . $dataFolder . DIRECTORY_SEPARATOR . "ranks.sqlite");
		$this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$this->pdo->exec("PRAGMA foreign_keys = ON");
		$this->initializeSchema();
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getProfile(string $uuid) : ?array{
		$stmt = $this->pdo->prepare("SELECT * FROM vision_player_profiles WHERE player_uuid = :uuid LIMIT 1");
		$stmt->execute([":uuid" => $uuid]);
		$row = $stmt->fetch(PDO::FETCH_ASSOC);
		return $row === false ? null : $row;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function upsertProfile(string $uuid, string $name, PlayerRank $playerRank = PlayerRank::NEWBIE, StaffRank $staffRank = StaffRank::NONE) : array{
		$existing = $this->getProfile($uuid);
		if($existing === null){
			$stmt = $this->pdo->prepare(
				"INSERT INTO vision_player_profiles (player_uuid, last_name, player_rank, staff_rank, rank_points, total_logins, last_login_at, created_at, updated_at)\n" .
				"VALUES (:uuid, :name, :player_rank, :staff_rank, :rank_points, :total_logins, :last_login_at, :created_at, :updated_at)"
			);
			$stmt->execute([
				":uuid" => $uuid,
				":name" => $name,
				":player_rank" => $playerRank->value,
				":staff_rank" => $staffRank->value,
				":rank_points" => 0,
				":total_logins" => 0,
				":last_login_at" => 0,
				":created_at" => time(),
				":updated_at" => time(),
			]);
		}else{
			$stmt = $this->pdo->prepare(
				"UPDATE vision_player_profiles\n" .
				"SET last_name = :name, updated_at = :updated_at\n" .
				"WHERE player_uuid = :uuid"
			);
			$stmt->execute([
				":uuid" => $uuid,
				":name" => $name,
				":updated_at" => time(),
			]);
		}

		return $this->getProfile($uuid) ?? [];
	}

	public function markLogin(string $uuid) : void{
		$stmt = $this->pdo->prepare(
			"UPDATE vision_player_profiles\n" .
			"SET total_logins = total_logins + 1, last_login_at = :last_login_at, updated_at = :updated_at\n" .
			"WHERE player_uuid = :uuid"
		);
		$stmt->execute([
			":uuid" => $uuid,
			":last_login_at" => time(),
			":updated_at" => time(),
		]);
	}

	public function setPlayerRank(string $uuid, PlayerRank $rank) : void{
		$stmt = $this->pdo->prepare(
			"UPDATE vision_player_profiles SET player_rank = :rank, updated_at = :updated_at WHERE player_uuid = :uuid"
		);
		$stmt->execute([
			":rank" => $rank->value,
			":uuid" => $uuid,
			":updated_at" => time(),
		]);
	}

	public function setStaffRank(string $uuid, StaffRank $rank) : void{
		$stmt = $this->pdo->prepare(
			"UPDATE vision_player_profiles SET staff_rank = :rank, updated_at = :updated_at WHERE player_uuid = :uuid"
		);
		$stmt->execute([
			":rank" => $rank->value,
			":uuid" => $uuid,
			":updated_at" => time(),
		]);
	}

	public function addRankPoints(string $uuid, int $delta) : int{
		if($delta < 0){
			throw new RuntimeException("Rank point delta must be positive");
		}
		$profile = $this->getProfile($uuid);
		if($profile === null){
			throw new RuntimeException("Profile does not exist");
		}

		$points = (int) ($profile["rank_points"] ?? 0) + $delta;
		$stmt = $this->pdo->prepare(
			"UPDATE vision_player_profiles SET rank_points = :points, updated_at = :updated_at WHERE player_uuid = :uuid"
		);
		$stmt->execute([
			":points" => $points,
			":updated_at" => time(),
			":uuid" => $uuid,
		]);
		return $points;
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function listProfiles() : array{
		$stmt = $this->pdo->query("SELECT * FROM vision_player_profiles ORDER BY staff_rank DESC, player_rank DESC, last_name ASC");
		return $stmt === false ? [] : $stmt->fetchAll(PDO::FETCH_ASSOC);
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function listTopByPoints(int $limit = 10) : array{
		$stmt = $this->pdo->prepare(
			"SELECT * FROM vision_player_profiles ORDER BY rank_points DESC, total_logins DESC, updated_at DESC LIMIT :limit"
		);
		$stmt->bindValue(":limit", $limit, PDO::PARAM_INT);
		$stmt->execute();
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}

	private function hasColumn(string $table, string $column) : bool{
		$stmt = $this->pdo->query("PRAGMA table_info(" . $table . ")");
		if($stmt === false){
			return false;
		}
		foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $entry){
			if(strtolower((string) ($entry["name"] ?? "")) === strtolower($column)){
				return true;
			}
		}

		return false;
	}

	private function initializeSchema() : void{
		$this->pdo->exec(
			"CREATE TABLE IF NOT EXISTS vision_player_profiles (\n" .
			"  id INTEGER PRIMARY KEY AUTOINCREMENT,\n" .
			"  player_uuid TEXT NOT NULL UNIQUE,\n" .
			"  last_name TEXT NOT NULL,\n" .
			"  player_rank TEXT NOT NULL,\n" .
			"  staff_rank TEXT NOT NULL,\n" .
			"  created_at INTEGER NOT NULL,\n" .
			"  updated_at INTEGER NOT NULL\n" .
			")"
		);

		$this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_vision_player_profiles_staff_rank ON vision_player_profiles (staff_rank)");
		if(!$this->hasColumn("vision_player_profiles", "rank_points")){
			$this->pdo->exec("ALTER TABLE vision_player_profiles ADD COLUMN rank_points INTEGER NOT NULL DEFAULT 0");
		}
		if(!$this->hasColumn("vision_player_profiles", "total_logins")){
			$this->pdo->exec("ALTER TABLE vision_player_profiles ADD COLUMN total_logins INTEGER NOT NULL DEFAULT 0");
		}
		if(!$this->hasColumn("vision_player_profiles", "last_login_at")){
			$this->pdo->exec("ALTER TABLE vision_player_profiles ADD COLUMN last_login_at INTEGER NOT NULL DEFAULT 0");
		}
		$this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_vision_player_profiles_rank_points ON vision_player_profiles (rank_points)");
	}
}
