<?php

declare(strict_types=1);

namespace vision\module\faction;

use InvalidArgumentException;
use pocketmine\player\Player;
use RuntimeException;
use function preg_match;
use function strlen;
use function strtolower;
use function substr;
use function strtoupper;
use function time;
use function trim;

final class FactionService{
	public function __construct(
		private FactionDatabaseManager $database,
		private array $config = []
	){
	}

	public function getDatabase() : FactionDatabaseManager{
		return $this->database;
	}

	public function validateFactionName(string $name) : string{
		$name = trim($name);
		if($name === "" || strlen($name) < 3 || strlen($name) > 16){
			throw new InvalidArgumentException("Faction names must be 3-16 characters long");
		}

		if(!preg_match('/^[A-Za-z0-9_]+$/', $name)){
			throw new InvalidArgumentException("Faction names may only contain letters, numbers, and underscores");
		}

		return $name;
	}

	public function normalizeTag(?string $tag, string $name) : string{
		$tag = $tag !== null ? strtoupper(trim($tag)) : strtoupper(substr($name, 0, 3));
		if($tag === "" || strlen($tag) < 2 || strlen($tag) > 5){
			throw new InvalidArgumentException("Faction tags must be 2-5 characters long");
		}

		if(!preg_match('/^[A-Z0-9]+$/', $tag)){
			throw new InvalidArgumentException("Faction tags may only contain letters and numbers");
		}

		return $tag;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function createFaction(Player $owner, string $name, ?string $tag = null) : array{
		$name = $this->validateFactionName($name);
		$tag = $this->normalizeTag($tag, $name);
		$this->database->clearExpiredInvites(time());

		if($this->database->getFactionByPlayerUuid($owner->getUniqueId()->toString()) !== null){
			throw new RuntimeException("You are already in a faction");
		}

		if($this->database->getFactionByName($name) !== null){
			throw new RuntimeException("That faction name is already taken");
		}
		if($this->database->getFactionByTag($tag) !== null){
			throw new RuntimeException("That faction tag is already taken");
		}

		$factionId = $this->database->createFaction($name, $tag, $owner->getUniqueId()->toString(), $owner->getName());
		$this->database->addMember($factionId, $owner->getUniqueId()->toString(), $owner->getName(), FactionRank::OWNER);
		return $this->database->getFactionById($factionId) ?? [];
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getFactionByName(string $name) : ?array{
		return $this->database->getFactionByName($name);
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getFactionForPlayer(Player $player) : ?array{
		return $this->database->getFactionByPlayerUuid($player->getUniqueId()->toString());
	}

	public function syncMemberIdentity(Player $player) : void{
		$this->database->updateMemberName($player->getUniqueId()->toString(), $player->getName());
	}

	public function getPlayerRank(Player $player) : ?FactionRank{
		$member = $this->database->getMember($player->getUniqueId()->toString());
		if($member === null){
			return null;
		}

		return FactionRank::tryFromInput((string) $member["rank"]);
	}

	public function getFactionRank(Player $player) : ?FactionRank{
		return $this->getPlayerRank($player);
	}

	public function getFactionMarker(FactionRank $rank) : string{
		return match($rank){
			FactionRank::OWNER => "+++",
			FactionRank::CO_LEADER => "++",
			FactionRank::CAPTAIN => "+",
			FactionRank::OFFICER => "***",
			FactionRank::MEMBER => "**",
			FactionRank::RECRUIT => "*",
		};
	}

	public function getFactionDisplayToken(Player $player) : string{
		$faction = $this->getFactionForPlayer($player);
		$rank = $this->getPlayerRank($player);
		if($faction === null || $rank === null){
			return "";
		}

		return "&8[&b" . (string) $faction["tag"] . $this->getFactionMarker($rank) . "&8]";
	}

	public function requireMemberFaction(Player $player) : array{
		$faction = $this->getFactionForPlayer($player);
		if($faction === null){
			throw new RuntimeException("You are not in a faction");
		}

		return $faction;
	}

	public function requireFactionRank(Player $player) : FactionRank{
		$rank = $this->getPlayerRank($player);
		if($rank === null){
			throw new RuntimeException("Faction rank data is missing");
		}

		return $rank;
	}

	private function requireSameFaction(Player $actor, Player $target) : array{
		$actorFaction = $this->requireMemberFaction($actor);
		$targetFaction = $this->requireMemberFaction($target);
		if((int) $actorFaction["id"] !== (int) $targetFaction["id"]){
			throw new RuntimeException("You can only manage members inside your own faction");
		}

		return $actorFaction;
	}

	private function assertHigherRank(Player $actor, Player $target, string $message) : void{
		$actorRank = $this->requireFactionRank($actor);
		$targetRank = $this->requireFactionRank($target);
		if($actorRank->power() <= $targetRank->power()){
			throw new RuntimeException($message);
		}
	}

	public function promoteMember(Player $actor, Player $target) : FactionRank{
		return $this->changeMemberRank($actor, $target, true);
	}

	public function demoteMember(Player $actor, Player $target) : FactionRank{
		return $this->changeMemberRank($actor, $target, false);
	}

	public function setFactionCredits(int $factionId, int $credits) : int{
		if($credits < 0){
			throw new InvalidArgumentException("Credit balance cannot be negative");
		}

		$this->database->setFactionCredits($factionId, $credits);
		return $credits;
	}

	public function addFactionCredits(int $factionId, int $amount) : int{
		if($amount < 0){
			throw new InvalidArgumentException("Credit amount must be positive");
		}

		return $this->database->adjustFactionCredits($factionId, $amount);
	}

	public function spendFactionCredits(int $factionId, int $amount) : bool{
		if($amount < 0){
			throw new InvalidArgumentException("Credit amount must be positive");
		}

		$faction = $this->database->getFactionById($factionId);
		if($faction === null){
			throw new RuntimeException("Faction does not exist");
		}

		$current = (int) $faction["credits"];
		if($current < $amount){
			return false;
		}

		$this->database->setFactionCredits($factionId, $current - $amount);
		return true;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getClaimAt(string $worldName, int $chunkX, int $chunkZ) : ?array{
		return $this->database->getClaimByChunk($worldName, $chunkX, $chunkZ);
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function listClaims(int $factionId) : array{
		return $this->database->listClaimsByFaction($factionId);
	}

	public function countClaims(int $factionId) : int{
		return $this->database->countClaimsByFaction($factionId);
	}

	public function claimChunk(Player $actor, int $factionId, string $worldName, int $chunkX, int $chunkZ) : void{
		if($this->database->getClaimByChunk($worldName, $chunkX, $chunkZ) !== null){
			throw new RuntimeException("That chunk is already claimed");
		}

		$this->database->addClaim(
			$factionId,
			$worldName,
			$chunkX,
			$chunkZ,
			$actor->getUniqueId()->toString(),
			$actor->getName()
		);
	}

	public function unclaimChunk(string $worldName, int $chunkX, int $chunkZ) : void{
		if(!$this->database->removeClaimByChunk($worldName, $chunkX, $chunkZ)){
			throw new RuntimeException("That chunk is not claimed");
		}
	}

	public function setFactionHome(Player $actor, int $factionId) : void{
		$location = $actor->getPosition();
		$this->database->setFactionHome(
			$factionId,
			$location->getWorld()->getFolderName(),
			$location->x,
			$location->y,
			$location->z,
			$actor->getLocation()->yaw,
			$actor->getLocation()->pitch
		);
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getFactionHome(int $factionId) : ?array{
		return $this->database->getFactionHome($factionId);
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function listFactions() : array{
		return $this->database->listFactions();
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function listMembers(int $factionId) : array{
		return $this->database->listMembers($factionId);
	}

	public function countMembers(int $factionId) : int{
		return $this->database->countMembers($factionId);
	}

	public function invitePlayer(Player $actor, Player $target) : void{
		$actorFaction = $this->requireMemberFaction($actor);
		$actorRank = $this->requireFactionRank($actor);
		if(!$actorRank->canInviteMembers()){
			throw new RuntimeException("Your faction rank cannot invite players");
		}
		if($this->getFactionForPlayer($target) !== null){
			throw new RuntimeException("That player is already in a faction");
		}

		$inviteLifetime = (int) ($this->config["invite_lifetime_seconds"] ?? 300);
		$this->database->clearExpiredInvites(time());
		$this->database->createInvite(
			(int) $actorFaction["id"],
			$target->getUniqueId()->toString(),
			$target->getName(),
			$actor->getUniqueId()->toString(),
			$actor->getName(),
			time() + $inviteLifetime
		);
	}

	public function listInvitesForFaction(int $factionId) : array{
		$this->database->clearExpiredInvites(time());
		return $this->database->listInvitesForFaction($factionId);
	}

	public function listInvitesForPlayer(Player $player) : array{
		$this->database->clearExpiredInvites(time());
		return $this->database->listInvitesForPlayer($player->getUniqueId()->toString());
	}

	public function joinFactionByName(Player $player, string $factionName) : array{
		if($this->getFactionForPlayer($player) !== null){
			throw new RuntimeException("You are already in a faction");
		}

		$faction = $this->database->getFactionByName($factionName);
		if($faction === null){
			throw new RuntimeException("Faction not found");
		}
		$this->database->clearExpiredInvites(time());
		$invite = $this->database->getInviteForPlayer((int) $faction["id"], $player->getUniqueId()->toString());
		if($invite === null){
			throw new RuntimeException("You do not have an invite to that faction");
		}

		$this->database->addMember((int) $faction["id"], $player->getUniqueId()->toString(), $player->getName(), FactionRank::RECRUIT);
		$this->database->revokeInvitesForPlayer($player->getUniqueId()->toString());
		return $this->database->getFactionById((int) $faction["id"]) ?? $faction;
	}

	public function leaveFaction(Player $player) : void{
		$faction = $this->requireMemberFaction($player);
		$rank = $this->requireFactionRank($player);
		if($rank === FactionRank::OWNER){
			throw new RuntimeException("Owners must transfer ownership or disband before leaving");
		}

		$this->database->removeMember($player->getUniqueId()->toString());
		$this->database->revokeInvitesForPlayer($player->getUniqueId()->toString());
	}

	public function kickMember(Player $actor, Player $target) : void{
		$this->requireSameFaction($actor, $target);
		$actorRank = $this->requireFactionRank($actor);
		if(!$actorRank->canKickMembers()){
			throw new RuntimeException("Your faction rank cannot kick members");
		}
		$this->assertHigherRank($actor, $target, "You cannot kick a member with equal or higher rank");

		$this->database->removeMember($target->getUniqueId()->toString());
		$this->database->revokeInvitesForPlayer($target->getUniqueId()->toString());
	}

	public function transferOwnership(Player $owner, Player $target) : void{
		$faction = $this->requireSameFaction($owner, $target);
		$ownerRank = $this->requireFactionRank($owner);
		if(!$ownerRank->canTransferOwnership()){
			throw new RuntimeException("Only the faction owner can transfer ownership");
		}

		$this->database->setMemberRank($owner->getUniqueId()->toString(), FactionRank::CO_LEADER);
		$this->database->setMemberRank($target->getUniqueId()->toString(), FactionRank::OWNER);
		$this->database->setFactionOwner((int) $faction["id"], $target->getUniqueId()->toString(), $target->getName());
	}

	public function disbandFaction(Player $actor) : array{
		$faction = $this->requireMemberFaction($actor);
		$rank = $this->requireFactionRank($actor);
		if(!$rank->canDisband()){
			throw new RuntimeException("Your rank cannot disband this faction");
		}
		$members = $this->database->listMembers((int) $faction["id"]);
		$this->database->deleteFaction((int) $faction["id"]);
		return $members;
	}

	public function setMemberRankExplicit(Player $actor, Player $target, FactionRank $newRank) : FactionRank{
		$this->requireSameFaction($actor, $target);
		$actorRank = $this->requireFactionRank($actor);
		$targetRank = $this->requireFactionRank($target);
		if(!$actorRank->canManageMembers()){
			throw new RuntimeException("Your rank is not high enough to manage members");
		}
		if($actorRank->power() <= $targetRank->power() || $actorRank->power() <= $newRank->power()){
			throw new RuntimeException("You cannot set ranks equal to or higher than your own");
		}
		if($targetRank === FactionRank::OWNER){
			throw new RuntimeException("Use transfer ownership instead");
		}

		$this->database->setMemberRank($target->getUniqueId()->toString(), $newRank);
		return $newRank;
	}

	public function setFactionMotd(Player $actor, string $motd) : void{
		$faction = $this->requireMemberFaction($actor);
		$rank = $this->requireFactionRank($actor);
		if(!$rank->canManageMotd()){
			throw new RuntimeException("Your faction rank cannot update the MOTD");
		}

		$motd = trim($motd);
		if(strlen($motd) > 96){
			throw new RuntimeException("Faction MOTD may not exceed 96 characters");
		}

		$this->database->setFactionMotd((int) $faction["id"], $motd);
	}

	private function changeMemberRank(Player $actor, Player $target, bool $promote) : FactionRank{
		$this->requireSameFaction($actor, $target);
		$actorRank = $this->requireFactionRank($actor);
		$targetRank = $this->requireFactionRank($target);
		if(!$actorRank->canManageMembers()){
			throw new RuntimeException("Your rank is not high enough to manage members");
		}
		if($actorRank->power() <= $targetRank->power()){
			throw new RuntimeException("You cannot manage a member with equal or higher rank");
		}
		if($targetRank === FactionRank::OWNER){
			throw new RuntimeException("Use transfer ownership instead");
		}

		$newRank = $promote ? $targetRank->promoted() : $targetRank->demoted();
		if($newRank === null){
			throw new RuntimeException($promote ? "That member is already at their highest rank" : "That member is already at their lowest rank");
		}

		$this->database->setMemberRank($target->getUniqueId()->toString(), $newRank);
		return $newRank;
	}
}
