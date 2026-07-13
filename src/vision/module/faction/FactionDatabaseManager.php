<?php

declare(strict_types=1);

namespace vision\module\faction;

use PDO;
use RuntimeException;
use vision\module\ModuleContext;
use function is_dir;
use function mkdir;
use function rtrim;
use function strtolower;
use function time;
use function trim;

final class FactionDatabaseManager{
	private PDO $pdo;

	public function __construct(
		ModuleContext $context
	){
		$dataFolder = rtrim($context->getDataFolder(), "\\/") . DIRECTORY_SEPARATOR . "data";
		if(!is_dir($dataFolder) && !mkdir($dataFolder, 0777, true) && !is_dir($dataFolder)){
			throw new RuntimeException("Unable to create faction data directory");
		}

		$this->pdo = new PDO("sqlite:" . $dataFolder . DIRECTORY_SEPARATOR . "factions.sqlite");
		$this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$this->pdo->exec("PRAGMA foreign_keys = ON");
		$this->initializeSchema();
	}

	public function createFaction(string $name, string $tag, string $ownerUuid, string $ownerName) : int{
		$stmt = $this->pdo->prepare(
			"INSERT INTO vision_factions (name, tag, owner_uuid, owner_name, motd, credits, created_at, updated_at)\n" .
			"VALUES (:name, :tag, :owner_uuid, :owner_name, :motd, 0, :created_at, :updated_at)"
		);
		$stmt->execute([
			":name" => $name,
			":tag" => $tag,
			":owner_uuid" => $ownerUuid,
			":owner_name" => $ownerName,
			":motd" => "",
			":created_at" => time(),
			":updated_at" => time(),
		]);

		return (int) $this->pdo->lastInsertId();
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getFactionByName(string $name) : ?array{
		$stmt = $this->pdo->prepare("SELECT * FROM vision_factions WHERE lower(name) = lower(:name) LIMIT 1");
		$stmt->execute([":name" => trim($name)]);
		$row = $stmt->fetch(PDO::FETCH_ASSOC);
		return $row === false ? null : $row;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getFactionByTag(string $tag) : ?array{
		$stmt = $this->pdo->prepare("SELECT * FROM vision_factions WHERE lower(tag) = lower(:tag) LIMIT 1");
		$stmt->execute([":tag" => trim($tag)]);
		$row = $stmt->fetch(PDO::FETCH_ASSOC);
		return $row === false ? null : $row;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getFactionById(int $id) : ?array{
		$stmt = $this->pdo->prepare("SELECT * FROM vision_factions WHERE id = :id LIMIT 1");
		$stmt->execute([":id" => $id]);
		$row = $stmt->fetch(PDO::FETCH_ASSOC);
		return $row === false ? null : $row;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getFactionByPlayerUuid(string $uuid) : ?array{
		$stmt = $this->pdo->prepare(
			"SELECT f.*\n" .
			"FROM vision_faction_members m\n" .
			"INNER JOIN vision_factions f ON f.id = m.faction_id\n" .
			"WHERE m.player_uuid = :uuid\n" .
			"LIMIT 1"
		);
		$stmt->execute([":uuid" => $uuid]);
		$row = $stmt->fetch(PDO::FETCH_ASSOC);
		return $row === false ? null : $row;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getMember(string $uuid) : ?array{
		$stmt = $this->pdo->prepare("SELECT * FROM vision_faction_members WHERE player_uuid = :uuid LIMIT 1");
		$stmt->execute([":uuid" => $uuid]);
		$row = $stmt->fetch(PDO::FETCH_ASSOC);
		return $row === false ? null : $row;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getMemberByName(int $factionId, string $name) : ?array{
		$stmt = $this->pdo->prepare(
			"SELECT * FROM vision_faction_members WHERE faction_id = :faction_id AND lower(player_name) = lower(:name) LIMIT 1"
		);
		$stmt->execute([
			":faction_id" => $factionId,
			":name" => trim($name),
		]);
		$row = $stmt->fetch(PDO::FETCH_ASSOC);
		return $row === false ? null : $row;
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function listFactions() : array{
		$stmt = $this->pdo->query(
			"SELECT f.*, (SELECT COUNT(*) FROM vision_faction_members m WHERE m.faction_id = f.id) AS member_count\n" .
			"FROM vision_factions f\n" .
			"ORDER BY f.credits DESC, member_count DESC, f.created_at ASC"
		);
		return $stmt === false ? [] : $stmt->fetchAll(PDO::FETCH_ASSOC);
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function listMembers(int $factionId) : array{
		$stmt = $this->pdo->prepare("SELECT * FROM vision_faction_members WHERE faction_id = :id ORDER BY joined_at ASC");
		$stmt->execute([":id" => $factionId]);
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}

	public function countMembers(int $factionId) : int{
		$stmt = $this->pdo->prepare("SELECT COUNT(*) FROM vision_faction_members WHERE faction_id = :faction_id");
		$stmt->execute([":faction_id" => $factionId]);
		return (int) $stmt->fetchColumn();
	}

	public function addMember(int $factionId, string $playerUuid, string $playerName, FactionRank $rank) : void{
		$stmt = $this->pdo->prepare(
			"INSERT INTO vision_faction_members (faction_id, player_uuid, player_name, rank, joined_at)\n" .
			"VALUES (:faction_id, :player_uuid, :player_name, :rank, :joined_at)"
		);
		$stmt->execute([
			":faction_id" => $factionId,
			":player_uuid" => $playerUuid,
			":player_name" => $playerName,
			":rank" => $rank->value,
			":joined_at" => time(),
		]);
	}

	public function setMemberRank(string $playerUuid, FactionRank $rank) : void{
		$stmt = $this->pdo->prepare("UPDATE vision_faction_members SET rank = :rank WHERE player_uuid = :uuid");
		$stmt->execute([
			":rank" => $rank->value,
			":uuid" => $playerUuid,
		]);
	}

	public function updateMemberName(string $playerUuid, string $playerName) : void{
		$stmt = $this->pdo->prepare("UPDATE vision_faction_members SET player_name = :name WHERE player_uuid = :uuid");
		$stmt->execute([
			":uuid" => $playerUuid,
			":name" => $playerName,
		]);
	}

	public function removeMember(string $playerUuid) : void{
		$stmt = $this->pdo->prepare("DELETE FROM vision_faction_members WHERE player_uuid = :uuid");
		$stmt->execute([":uuid" => $playerUuid]);
	}

	public function deleteFaction(int $factionId) : void{
		$stmt = $this->pdo->prepare("DELETE FROM vision_factions WHERE id = :id");
		$stmt->execute([":id" => $factionId]);
	}

	public function setFactionOwner(int $factionId, string $ownerUuid, string $ownerName) : void{
		$stmt = $this->pdo->prepare(
			"UPDATE vision_factions SET owner_uuid = :owner_uuid, owner_name = :owner_name, updated_at = :updated_at WHERE id = :id"
		);
		$stmt->execute([
			":id" => $factionId,
			":owner_uuid" => $ownerUuid,
			":owner_name" => $ownerName,
			":updated_at" => time(),
		]);
	}

	public function setFactionMotd(int $factionId, string $motd) : void{
		$stmt = $this->pdo->prepare("UPDATE vision_factions SET motd = :motd, updated_at = :updated_at WHERE id = :id");
		$stmt->execute([
			":id" => $factionId,
			":motd" => $motd,
			":updated_at" => time(),
		]);
	}

	public function setFactionCredits(int $factionId, int $credits) : void{
		$stmt = $this->pdo->prepare("UPDATE vision_factions SET credits = :credits, updated_at = :updated_at WHERE id = :id");
		$stmt->execute([
			":credits" => $credits,
			":id" => $factionId,
			":updated_at" => time(),
		]);
	}

	public function adjustFactionCredits(int $factionId, int $delta) : int{
		$faction = $this->getFactionById($factionId);
		if($faction === null){
			throw new RuntimeException("Faction {$factionId} does not exist");
		}

		$credits = (int) $faction["credits"] + $delta;
		$this->setFactionCredits($factionId, $credits);
		return $credits;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getClaimByChunk(string $worldName, int $chunkX, int $chunkZ) : ?array{
		$stmt = $this->pdo->prepare(
			"SELECT * FROM vision_faction_claims WHERE lower(world_name) = lower(:world_name) AND chunk_x = :chunk_x AND chunk_z = :chunk_z LIMIT 1"
		);
		$stmt->execute([
			":world_name" => trim($worldName),
			":chunk_x" => $chunkX,
			":chunk_z" => $chunkZ,
		]);
		$row = $stmt->fetch(PDO::FETCH_ASSOC);
		return $row === false ? null : $row;
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function listClaimsByFaction(int $factionId) : array{
		$stmt = $this->pdo->prepare("SELECT * FROM vision_faction_claims WHERE faction_id = :id ORDER BY world_name ASC, chunk_x ASC, chunk_z ASC");
		$stmt->execute([":id" => $factionId]);
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}

	public function countClaimsByFaction(int $factionId) : int{
		$stmt = $this->pdo->prepare("SELECT COUNT(*) FROM vision_faction_claims WHERE faction_id = :id");
		$stmt->execute([":id" => $factionId]);
		return (int) $stmt->fetchColumn();
	}

	public function addClaim(int $factionId, string $worldName, int $chunkX, int $chunkZ, string $claimedByUuid, string $claimedByName) : void{
		$stmt = $this->pdo->prepare(
			"INSERT INTO vision_faction_claims (faction_id, world_name, chunk_x, chunk_z, claimed_by_uuid, claimed_by_name, claimed_at)\n" .
			"VALUES (:faction_id, :world_name, :chunk_x, :chunk_z, :claimed_by_uuid, :claimed_by_name, :claimed_at)"
		);
		$stmt->execute([
			":faction_id" => $factionId,
			":world_name" => trim($worldName),
			":chunk_x" => $chunkX,
			":chunk_z" => $chunkZ,
			":claimed_by_uuid" => $claimedByUuid,
			":claimed_by_name" => $claimedByName,
			":claimed_at" => time(),
		]);
	}

	public function removeClaimByChunk(string $worldName, int $chunkX, int $chunkZ) : bool{
		$stmt = $this->pdo->prepare(
			"DELETE FROM vision_faction_claims WHERE lower(world_name) = lower(:world_name) AND chunk_x = :chunk_x AND chunk_z = :chunk_z"
		);
		$stmt->execute([
			":world_name" => trim($worldName),
			":chunk_x" => $chunkX,
			":chunk_z" => $chunkZ,
		]);
		return $stmt->rowCount() > 0;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getFactionHome(int $factionId) : ?array{
		$stmt = $this->pdo->prepare("SELECT * FROM vision_faction_homes WHERE faction_id = :id LIMIT 1");
		$stmt->execute([":id" => $factionId]);
		$row = $stmt->fetch(PDO::FETCH_ASSOC);
		return $row === false ? null : $row;
	}

	public function setFactionHome(int $factionId, string $worldName, float $x, float $y, float $z, float $yaw, float $pitch) : void{
		$stmt = $this->pdo->prepare(
			"INSERT INTO vision_faction_homes (faction_id, world_name, x, y, z, yaw, pitch, updated_at)\n" .
			"VALUES (:faction_id, :world_name, :x, :y, :z, :yaw, :pitch, :updated_at)\n" .
			"ON CONFLICT(faction_id) DO UPDATE SET\n" .
			"  world_name = excluded.world_name,\n" .
			"  x = excluded.x,\n" .
			"  y = excluded.y,\n" .
			"  z = excluded.z,\n" .
			"  yaw = excluded.yaw,\n" .
			"  pitch = excluded.pitch,\n" .
			"  updated_at = excluded.updated_at"
		);
		$stmt->execute([
			":faction_id" => $factionId,
			":world_name" => trim($worldName),
			":x" => $x,
			":y" => $y,
			":z" => $z,
			":yaw" => $yaw,
			":pitch" => $pitch,
			":updated_at" => time(),
		]);
	}

	public function createInvite(int $factionId, string $targetUuid, string $targetName, string $inviterUuid, string $inviterName, int $expiresAt) : void{
		$stmt = $this->pdo->prepare(
			"INSERT INTO vision_faction_invites (faction_id, target_uuid, target_name, inviter_uuid, inviter_name, created_at, expires_at)\n" .
			"VALUES (:faction_id, :target_uuid, :target_name, :inviter_uuid, :inviter_name, :created_at, :expires_at)\n" .
			"ON CONFLICT(faction_id, target_uuid) DO UPDATE SET\n" .
			"  target_name = excluded.target_name,\n" .
			"  inviter_uuid = excluded.inviter_uuid,\n" .
			"  inviter_name = excluded.inviter_name,\n" .
			"  created_at = excluded.created_at,\n" .
			"  expires_at = excluded.expires_at"
		);
		$stmt->execute([
			":faction_id" => $factionId,
			":target_uuid" => $targetUuid,
			":target_name" => $targetName,
			":inviter_uuid" => $inviterUuid,
			":inviter_name" => $inviterName,
			":created_at" => time(),
			":expires_at" => $expiresAt,
		]);
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getInviteForPlayer(int $factionId, string $targetUuid) : ?array{
		$stmt = $this->pdo->prepare(
			"SELECT * FROM vision_faction_invites WHERE faction_id = :faction_id AND target_uuid = :target_uuid LIMIT 1"
		);
		$stmt->execute([
			":faction_id" => $factionId,
			":target_uuid" => $targetUuid,
		]);
		$row = $stmt->fetch(PDO::FETCH_ASSOC);
		return $row === false ? null : $row;
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function listInvitesForFaction(int $factionId) : array{
		$stmt = $this->pdo->prepare(
			"SELECT * FROM vision_faction_invites WHERE faction_id = :faction_id ORDER BY created_at DESC"
		);
		$stmt->execute([":faction_id" => $factionId]);
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function listInvitesForPlayer(string $targetUuid) : array{
		$stmt = $this->pdo->prepare(
			"SELECT i.*, f.name AS faction_name, f.tag AS faction_tag\n" .
			"FROM vision_faction_invites i\n" .
			"INNER JOIN vision_factions f ON f.id = i.faction_id\n" .
			"WHERE i.target_uuid = :target_uuid\n" .
			"ORDER BY i.created_at DESC"
		);
		$stmt->execute([":target_uuid" => $targetUuid]);
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}

	public function revokeInvite(int $factionId, string $targetUuid) : void{
		$stmt = $this->pdo->prepare(
			"DELETE FROM vision_faction_invites WHERE faction_id = :faction_id AND target_uuid = :target_uuid"
		);
		$stmt->execute([
			":faction_id" => $factionId,
			":target_uuid" => $targetUuid,
		]);
	}

	public function revokeInvitesForPlayer(string $targetUuid) : void{
		$stmt = $this->pdo->prepare("DELETE FROM vision_faction_invites WHERE target_uuid = :target_uuid");
		$stmt->execute([":target_uuid" => $targetUuid]);
	}

	public function clearExpiredInvites(int $currentTime) : void{
		$stmt = $this->pdo->prepare("DELETE FROM vision_faction_invites WHERE expires_at <= :current_time");
		$stmt->execute([":current_time" => $currentTime]);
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
			"CREATE TABLE IF NOT EXISTS vision_factions (\n" .
			"  id INTEGER PRIMARY KEY AUTOINCREMENT,\n" .
			"  name TEXT NOT NULL UNIQUE,\n" .
			"  tag TEXT NOT NULL,\n" .
			"  owner_uuid TEXT NOT NULL,\n" .
			"  owner_name TEXT NOT NULL,\n" .
			"  credits INTEGER NOT NULL DEFAULT 0,\n" .
			"  created_at INTEGER NOT NULL\n" .
			")"
		);
		if(!$this->hasColumn("vision_factions", "motd")){
			$this->pdo->exec("ALTER TABLE vision_factions ADD COLUMN motd TEXT NOT NULL DEFAULT ''");
		}
		if(!$this->hasColumn("vision_factions", "updated_at")){
			$this->pdo->exec("ALTER TABLE vision_factions ADD COLUMN updated_at INTEGER NOT NULL DEFAULT 0");
		}

		$this->pdo->exec(
			"CREATE TABLE IF NOT EXISTS vision_faction_members (\n" .
			"  id INTEGER PRIMARY KEY AUTOINCREMENT,\n" .
			"  faction_id INTEGER NOT NULL,\n" .
			"  player_uuid TEXT NOT NULL UNIQUE,\n" .
			"  player_name TEXT NOT NULL,\n" .
			"  rank TEXT NOT NULL,\n" .
			"  joined_at INTEGER NOT NULL,\n" .
			"  FOREIGN KEY (faction_id) REFERENCES vision_factions(id) ON DELETE CASCADE\n" .
			")"
		);

		$this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_vision_faction_members_faction_id ON vision_faction_members (faction_id)");

		$this->pdo->exec(
			"CREATE TABLE IF NOT EXISTS vision_faction_claims (\n" .
			"  id INTEGER PRIMARY KEY AUTOINCREMENT,\n" .
			"  faction_id INTEGER NOT NULL,\n" .
			"  world_name TEXT NOT NULL,\n" .
			"  chunk_x INTEGER NOT NULL,\n" .
			"  chunk_z INTEGER NOT NULL,\n" .
			"  claimed_by_uuid TEXT NOT NULL,\n" .
			"  claimed_by_name TEXT NOT NULL,\n" .
			"  claimed_at INTEGER NOT NULL,\n" .
			"  UNIQUE (world_name, chunk_x, chunk_z),\n" .
			"  FOREIGN KEY (faction_id) REFERENCES vision_factions(id) ON DELETE CASCADE\n" .
			")"
		);

		$this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_vision_faction_claims_faction_id ON vision_faction_claims (faction_id)");
		$this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_vision_faction_claims_world_chunk ON vision_faction_claims (world_name, chunk_x, chunk_z)");

		$this->pdo->exec(
			"CREATE TABLE IF NOT EXISTS vision_faction_homes (\n" .
			"  faction_id INTEGER PRIMARY KEY,\n" .
			"  world_name TEXT NOT NULL,\n" .
			"  x REAL NOT NULL,\n" .
			"  y REAL NOT NULL,\n" .
			"  z REAL NOT NULL,\n" .
			"  yaw REAL NOT NULL,\n" .
			"  pitch REAL NOT NULL,\n" .
			"  updated_at INTEGER NOT NULL,\n" .
			"  FOREIGN KEY (faction_id) REFERENCES vision_factions(id) ON DELETE CASCADE\n" .
			")"
		);

		$this->pdo->exec(
			"CREATE TABLE IF NOT EXISTS vision_faction_invites (\n" .
			"  id INTEGER PRIMARY KEY AUTOINCREMENT,\n" .
			"  faction_id INTEGER NOT NULL,\n" .
			"  target_uuid TEXT NOT NULL,\n" .
			"  target_name TEXT NOT NULL,\n" .
			"  inviter_uuid TEXT NOT NULL,\n" .
			"  inviter_name TEXT NOT NULL,\n" .
			"  created_at INTEGER NOT NULL,\n" .
			"  expires_at INTEGER NOT NULL,\n" .
			"  UNIQUE (faction_id, target_uuid),\n" .
			"  FOREIGN KEY (faction_id) REFERENCES vision_factions(id) ON DELETE CASCADE\n" .
			")"
		);
		$this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_vision_faction_invites_target_uuid ON vision_faction_invites (target_uuid)");
	}
}
