<?php

declare(strict_types=1);

namespace vision\module\claim;

use pocketmine\command\Command;
use pocketmine\event\Listener;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\player\Player;
use vision\command\ClaimCommand;
use vision\module\AbstractModule;
use vision\module\ModuleContext;
use vision\module\faction\FactionModule;
use function str_replace;

final class ClaimModule extends AbstractModule implements Listener{
	private ?Command $command = null;

	/**
	 * @var array<string, mixed>
	 */
	private array $config = [];

	protected function boot(ModuleContext $context) : void{
		$this->config = $context->getJsonResource("vision/modules/claim.json");
		$this->command = new ClaimCommand($this, $this->config);
		$this->command->setPermission("vision.claim.use");
		$context->getServer()->getCommandMap()->register("vision", $this->command);
		$context->getLogger()->info((string) ($this->config["messages"]["ready"] ?? "Claim protection ready"));
	}

	public function onDisable() : void{
		if($this->command !== null){
			$this->command->unregister($this->getContext()->getServer()->getCommandMap());
			$this->command = null;
		}
	}

	public function onBlockBreak(BlockBreakEvent $event) : void{
		if($this->isProtected($event->getPlayer(), $event->getBlock()->getPosition()->getWorld()->getFolderName(), $this->chunkX($event->getBlock()->getPosition()->getX()), $this->chunkZ($event->getBlock()->getPosition()->getZ()))){
			$event->cancel();
		}
	}

	public function onBlockPlace(BlockPlaceEvent $event) : void{
		$worldName = $event->getBlockAgainst()->getPosition()->getWorld()->getFolderName();
		foreach($event->getTransaction()->getBlocks() as [$x, $y, $z, $block]){
			if($this->isProtected($event->getPlayer(), $worldName, $this->chunkX($x), $this->chunkZ($z))){
				$event->cancel();
				return;
			}
		}
	}

	public function onPlayerInteract(PlayerInteractEvent $event) : void{
		if($event->getAction() !== PlayerInteractEvent::RIGHT_CLICK_BLOCK){
			return;
		}

		$position = $event->getBlock()->getPosition();
		if(!$this->isProtected($event->getPlayer(), $position->getWorld()->getFolderName(), $this->chunkX($position->getX()), $this->chunkZ($position->getZ()))){
			return;
		}

		$event->cancel();
		$event->setUseBlock(false);
		$event->setUseItem(false);
	}

	public function canManageClaims(Player $player) : bool{
		$service = $this->getFactionModule()->getService();
		$faction = $service->getFactionForPlayer($player);
		if($faction === null){
			return false;
		}

		$rank = $service->getPlayerRank($player);
		return $rank !== null && $rank->canManageClaims();
	}

	public function claimCurrentChunk(Player $player) : void{
		$service = $this->getFactionModule()->getService();
		$faction = $service->getFactionForPlayer($player);
		if($faction === null){
			throw new \RuntimeException((string) ($this->config["messages"]["not_in_faction"] ?? "You must be in a faction to claim land"));
		}

		$rank = $service->getPlayerRank($player);
		if($rank === null || !$rank->canManageClaims()){
			throw new \RuntimeException((string) ($this->config["messages"]["rank_denied"] ?? "Your rank cannot manage claims"));
		}

		$position = $player->getPosition();
		$worldName = $position->getWorld()->getFolderName();
		$chunkX = $this->chunkX($position->getX());
		$chunkZ = $this->chunkZ($position->getZ());
		$service->claimChunk($player, (int) $faction["id"], $worldName, $chunkX, $chunkZ);
	}

	public function unclaimCurrentChunk(Player $player) : void{
		$service = $this->getFactionModule()->getService();
		$faction = $service->getFactionForPlayer($player);
		if($faction === null){
			throw new \RuntimeException((string) ($this->config["messages"]["not_in_faction"] ?? "You must be in a faction to unclaim land"));
		}

		$rank = $service->getPlayerRank($player);
		if($rank === null || !$rank->canManageClaims()){
			throw new \RuntimeException((string) ($this->config["messages"]["rank_denied"] ?? "Your rank cannot manage claims"));
		}

		$position = $player->getPosition();
		$service->unclaimChunk($position->getWorld()->getFolderName(), $this->chunkX($position->getX()), $this->chunkZ($position->getZ()));
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getClaimAt(string $worldName, int $chunkX, int $chunkZ) : ?array{
		return $this->getFactionModule()->getService()->getClaimAt($worldName, $chunkX, $chunkZ);
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function listClaimsForFaction(int $factionId) : array{
		return $this->getFactionModule()->getService()->listClaims($factionId);
	}

	public function countClaimsForFaction(int $factionId) : int{
		return $this->getFactionModule()->getService()->countClaims($factionId);
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getFactionAt(string $worldName, int $chunkX, int $chunkZ) : ?array{
		$claim = $this->getClaimAt($worldName, $chunkX, $chunkZ);
		if($claim === null){
			return null;
		}

		return $this->getFactionModule()->getDatabase()->getFactionById((int) $claim["faction_id"]);
	}

	public function formatMessage(string $key, array $replace = []) : string{
		$message = (string) ($this->config["messages"][$key] ?? "");
		if($message === ""){
			return "";
		}

		return str_replace(array_keys($replace), array_values($replace), $message);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getConfig() : array{
		return $this->config;
	}

	private function isProtected(Player $player, string $worldName, int $chunkX, int $chunkZ) : bool{
		$claim = $this->getClaimAt($worldName, $chunkX, $chunkZ);
		if($claim === null){
			return false;
		}

		if($player->hasPermission("vision.claim.bypass")){
			return false;
		}

		$faction = $this->getFactionModule()->getService()->getFactionForPlayer($player);
		return $faction === null || (int) $faction["id"] !== (int) $claim["faction_id"];
	}

	private function chunkX(float|int $x) : int{
		return (int) floor(((float) $x) / 16);
	}

	private function chunkZ(float|int $z) : int{
		return (int) floor(((float) $z) / 16);
	}

	public function getFactionModule() : FactionModule{
		$module = $this->getContext()->getManager()->get("faction");
		if(!$module instanceof FactionModule){
			throw new \LogicException("Faction module is not available");
		}

		return $module;
	}
}
