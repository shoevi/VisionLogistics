<?php

declare(strict_types=1);

namespace vision\module\store;

use muqsit\invmenu\InvMenu;
use muqsit\invmenu\InvMenuHandler;
use muqsit\invmenu\transaction\InvMenuTransaction;
use muqsit\invmenu\transaction\InvMenuTransactionResult;
use pocketmine\command\Command;
use pocketmine\item\Item;
use pocketmine\item\LegacyStringToItemParser;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use RuntimeException;
use Throwable;
use vision\module\AbstractModule;
use vision\module\faction\FactionModule;
use vision\module\ModuleContext;
use vision\command\StoreCommand;
use function array_map;
use function strtolower;

final class StoreModule extends AbstractModule{
	private ?Command $command = null;

	/**
	 * @var list<StoreOffer>
	 */
	private array $offers = [];

	/**
	 * @var array<string, mixed>
	 */
	private array $config = [];

	protected function boot(ModuleContext $context) : void{
		$this->config = $context->getJsonResource("vision/modules/store.json");
		if(!InvMenuHandler::isRegistered()){
			InvMenuHandler::register($context->getPlugin());
		}

		$this->offers = [];
		foreach((array) ($this->config["offers"] ?? []) as $offerConfig){
			$rewards = [];
			foreach((array) ($offerConfig["rewards"] ?? []) as $rewardConfig){
				$rewards[] = $this->createItemFromConfig((string) ($rewardConfig["item"] ?? "air"), (int) ($rewardConfig["count"] ?? 1));
			}

			$this->offers[] = new StoreOffer(
				(int) ($offerConfig["slot"] ?? 0),
				(string) ($offerConfig["name"] ?? "Offer"),
				(int) ($offerConfig["price"] ?? 0),
				$rewards
			);
		}

		if($this->offers === []){
			$this->offers = [
				new StoreOffer(11, "Raid Kit", 250, [
					$this->createItemFromConfig("diamond_sword", 1),
					$this->createItemFromConfig("golden_apple", 16),
				]),
				new StoreOffer(13, "Base Supplies", 180, [
					$this->createItemFromConfig("ender_pearl", 16),
				]),
				new StoreOffer(15, "Defense Pack", 220, [
					$this->createItemFromConfig("diamond_chestplate", 1),
					$this->createItemFromConfig("arrow", 64),
				]),
			];
		}

		$this->command = new StoreCommand($this, $this->config);
		$this->command->setPermission("vision.store.use");
		$context->getServer()->getCommandMap()->register("vision", $this->command);
		$context->getLogger()->info((string) ($this->config["messages"]["ready"] ?? "Supply store ready"));
	}

	public function onDisable() : void{
		if($this->command !== null){
			$this->command->unregister($this->getContext()->getServer()->getCommandMap());
			$this->command = null;
		}
	}

	public function openStore(Player $player) : void{
		$menu = InvMenu::create(InvMenu::TYPE_DOUBLE_CHEST);
		$menu->setName(TextFormat::colorize((string) ($this->config["menu_name"] ?? "&bSupply &8| &7Store")));
		$menu->setListener(function(InvMenuTransaction $transaction) : InvMenuTransactionResult{
			return $this->handlePurchase($transaction);
		});

		$inventory = $menu->getInventory();
		$inventory->setItem(4, VanillaItems::CHERRY_HANGING_SIGN()->setCustomName(TextFormat::colorize((string) ($this->config["decor"]["title"] ?? "&bSupply Store"))));
		$inventory->setItem(22, VanillaItems::PAPER()->setCustomName(TextFormat::colorize((string) ($this->config["decor"]["info"] ?? "&7Faction credits are stored on your faction account."))));

		foreach($this->offers as $offer){
			$icon = VanillaItems::CHERRY_HANGING_SIGN();
			$icon->setCustomName(TextFormat::colorize("&b" . $offer->name));
			$icon->setLore([
				TextFormat::colorize(str_replace("{price}", (string) $offer->price, (string) ($this->config["offer_lore"]["cost"] ?? "&7Cost: &f{price}"))),
				TextFormat::colorize((string) ($this->config["offer_lore"]["hint"] ?? "&7Click to buy from the faction vault")),
			]);
			$inventory->setItem($offer->slot, $icon);
		}

		$menu->send($player, TextFormat::colorize((string) ($this->config["menu_name"] ?? "&bSupply &8| &7Store")));
	}

	private function handlePurchase(InvMenuTransaction $transaction) : InvMenuTransactionResult{
		$slot = $transaction->getAction()->getSlot();
		$offer = $this->getOfferBySlot($slot);
		if($offer === null){
			return $transaction->discard();
		}

		$player = $transaction->getPlayer();
		$factionModule = $this->getFactionModule();
		$faction = $factionModule->getService()->getFactionForPlayer($player);
		if($faction === null){
			$player->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["faction_required"] ?? "&cYou must be in a faction to use the store.")));
			return $transaction->discard();
		}

		$currencyLabel = (string) ($this->config["messages"]["faction_currency"] ?? "faction credits");
		$paid = $factionModule->getService()->spendFactionCredits((int) $faction["id"], $offer->price);

		if(!$paid){
			$player->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["insufficient"] ?? "&cYour faction does not have enough credits.")));
			return $transaction->discard();
		}

		$leftovers = $player->getInventory()->addItem(...array_map(static fn($item) => clone $item, $offer->rewards));
		if($leftovers !== []){
			$player->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["inventory_full"] ?? "&eYour inventory was full, some items were left on the ground.")));
			foreach($leftovers as $leftover){
				$player->getWorld()->dropItem($player->getPosition(), $leftover);
			}
		}

		$player->sendMessage(TextFormat::colorize(str_replace(
			["{name}", "{price}", "{currency}"],
			[$offer->name, (string) $offer->price, $currencyLabel],
			(string) ($this->config["messages"]["purchased"] ?? "&aPurchased &f{name}&a for &f{price}&a {currency}.")
		)));
		return $transaction->discard();
	}

	private function getOfferBySlot(int $slot) : ?StoreOffer{
		foreach($this->offers as $offer){
			if($offer->slot === $slot){
				return $offer;
			}
		}

		return null;
	}

	private function getFactionModule() : FactionModule{
		$module = $this->getContext()->getManager()->get("faction");
		if(!$module instanceof FactionModule){
			throw new RuntimeException("Faction module is not available");
		}

		return $module;
	}

	private function createItemFromConfig(string $id, int $count) : Item{
		$normalizedId = strtolower($id);
		$item = StringToItemParser::getInstance()->parse($normalizedId);
		if($item === null){
			try{
				$item = LegacyStringToItemParser::getInstance()->parse($normalizedId);
			}catch(Throwable $e){
				throw new RuntimeException("Unsupported store item id '{$id}' in store configuration", 0, $e);
			}
		}

		if($item === null || $item->isNull()){
			throw new RuntimeException("Unsupported store item id '{$id}' in store configuration");
		}

		$item->setCount($count);
		return $item;
	}
}
