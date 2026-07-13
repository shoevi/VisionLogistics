<?php

declare(strict_types=1);

namespace vision\module\enchant;

use muqsit\invmenu\InvMenu;
use muqsit\invmenu\InvMenuHandler;
use muqsit\invmenu\transaction\InvMenuTransaction;
use muqsit\invmenu\transaction\InvMenuTransactionResult;
use pocketmine\command\Command;
use pocketmine\entity\projectile\Projectile;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDeathEvent;
use pocketmine\event\entity\EntityShootBowEvent;
use pocketmine\event\entity\ProjectileHitEvent;
use pocketmine\event\Listener;
use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\inventory\transaction\action\SlotChangeAction;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\scheduler\TaskHandler;
use pocketmine\utils\TextFormat;
use pocketmine\world\sound\FireworkLaunchSound;
use RuntimeException;
use vision\command\EnchantCommand;
use vision\module\AbstractModule;
use vision\module\ModuleContext;
use vision\module\enchant\factory\BuiltInEnchantTypeFactory;
use vision\module\enchant\types\EnchantTrigger;
use vision\module\regions\RegionsModule;
use function array_merge;
use function microtime;
use function strtolower;

final class EnchantModule extends AbstractModule implements Listener{
	private const CRINGE_ENCHANT_ID = "cringe";

	private ?EnchantService $service = null;
	private ?Command $command = null;
	private ?TaskHandler $armorTickTask = null;

	/**
	 * @var array<string, float>
	 */
	private array $moveThrottle = [];

	/**
	 * @var array<int, array{player: string, item: Item}>
	 */
	private array $projectileSourceItems = [];

	/**
	 * @var array<string, mixed>
	 */
	private array $config = [];

	protected function boot(ModuleContext $context) : void{
		$this->config = $context->getJsonResource("vision/modules/enchant.json");
		$registry = new EnchantRegistry();
		$factory = new BuiltInEnchantTypeFactory();
		$registry->registerMany($factory->create());
		$this->service = new EnchantService(
			$registry,
			$this->config,
			$context->getScheduler(),
			static function() use ($context) : mixed{
				return $context->getManager()->get("customarmor");
			}
		);
		if(!InvMenuHandler::isRegistered()){
			InvMenuHandler::register($context->getPlugin());
		}

		$this->command = new EnchantCommand($this, $this->config);
		$this->command->setPermission("vision.enchant.use");
		$context->getServer()->getCommandMap()->register("vision", $this->command);

		$interval = max(20, (int) ($this->config["armor_tick_interval"] ?? 40));
		$this->armorTickTask = $context->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() use ($context) : void{
			foreach($context->getServer()->getOnlinePlayers() as $player){
				if(!$this->shouldDispatchArmorTick($player)){
					continue;
				}
				$armorItems = $this->getArmorItems($player);
				$this->getService()->dispatchTrigger($player, EnchantTrigger::ON_ARMOR_TICK, $armorItems[0], [
					"trigger" => EnchantTrigger::ON_ARMOR_TICK,
				], [$armorItems[1], $armorItems[2], $armorItems[3]]);
			}
		}), $interval);

		$context->getLogger()->info((string) ($this->config["messages"]["ready"] ?? "Enchant module ready"));
	}

	public function onDisable() : void{
		if($this->command !== null){
			$this->command->unregister($this->getContext()->getServer()->getCommandMap());
			$this->command = null;
		}
		if($this->armorTickTask !== null){
			$this->armorTickTask->cancel();
			$this->armorTickTask = null;
		}
		$this->moveThrottle = [];
		$this->projectileSourceItems = [];
	}

	public function onEntityDamageByEntity(EntityDamageByEntityEvent $event) : void{
		$damager = $event->getDamager();
		if($damager instanceof Player){
			$this->getService()->dispatchTrigger($damager, EnchantTrigger::ON_HIT, $damager->getInventory()->getItemInHand(), [
				"trigger" => EnchantTrigger::ON_HIT,
				"event" => $event,
			]);
			if($this->getService()->addChronoRelicCharge($damager, 4)){
				$damager->sendMessage(TextFormat::colorize("&d&lChrono Relic is fully charged! Right-click it now!"));
			}
		}

		$victim = $event->getEntity();
		if($victim instanceof Player){
			$armorItems = $this->getArmorItems($victim);
			$this->getService()->dispatchTrigger($victim, EnchantTrigger::ON_DAMAGED, $armorItems[0], [
				"trigger" => EnchantTrigger::ON_DAMAGED,
				"event" => $event,
			], [$armorItems[1], $armorItems[2], $armorItems[3]]);
			if($this->getService()->addChronoRelicCharge($victim, 2)){
				$victim->sendMessage(TextFormat::colorize("&d&lChrono Relic is fully charged! Right-click it now!"));
			}
		}
	}

	public function onEntityShootBow(EntityShootBowEvent $event) : void{
		$shooter = $event->getEntity();
		$projectile = $event->getProjectile();
		if(!$shooter instanceof Player || !$projectile instanceof Projectile){
			return;
		}

		$this->projectileSourceItems[$projectile->getId()] = [
			"player" => strtolower($shooter->getName()),
			"item" => clone $event->getBow(),
		];

		foreach($this->getService()->getAppliedEnchants($event->getBow()) as $applied){
			if($applied->id !== self::CRINGE_ENCHANT_ID){
				continue;
			}

			// Stack launch audio slightly for a louder "rocket volley" bow release.
			$world = $shooter->getWorld();
			$world->addSound($shooter->getLocation(), new FireworkLaunchSound());
			$world->addSound($shooter->getLocation(), new FireworkLaunchSound());
			break;
		}
	}

	public function onProjectileHit(ProjectileHitEvent $event) : void{
		$projectile = $event->getEntity();
		$owner = $projectile->getOwningEntity();
		if(!$owner instanceof Player){
			return;
		}

		$entry = $this->projectileSourceItems[$projectile->getId()] ?? null;
		unset($this->projectileSourceItems[$projectile->getId()]);
		$sourceItem = $entry !== null && (string) $entry["player"] === strtolower($owner->getName())
			? $entry["item"]
			: $owner->getInventory()->getItemInHand();

		$this->getService()->dispatchTrigger($owner, EnchantTrigger::ON_PROJECTILE_HIT, $sourceItem, [
			"trigger" => EnchantTrigger::ON_PROJECTILE_HIT,
			"event" => $event,
		]);
	}

	public function onEntityDeath(EntityDeathEvent $event) : void{
		$lastDamage = $event->getEntity()->getLastDamageCause();
		if(!$lastDamage instanceof EntityDamageByEntityEvent){
			return;
		}

		$damager = $lastDamage->getDamager();
		if(!$damager instanceof Player){
			return;
		}

		$this->getService()->dispatchTrigger($damager, EnchantTrigger::ON_KILL, $damager->getInventory()->getItemInHand(), [
			"trigger" => EnchantTrigger::ON_KILL,
			"event" => $lastDamage,
		]);
		if($this->getService()->addChronoRelicCharge($damager, 20)){
			$damager->sendMessage(TextFormat::colorize("&d&lChrono Relic is fully charged! Right-click it now!"));
		}
	}

	public function onItemUse(PlayerItemUseEvent $event) : void{
		$player = $event->getPlayer();
		$this->getService()->dispatchTrigger($player, EnchantTrigger::ON_USE, $event->getItem(), [
			"trigger" => EnchantTrigger::ON_USE,
		]);

		$utility = $this->getService()->extractUtilityItem($event->getItem());
		if($utility === null || !$this->getService()->isActiveUtilityId((string) $utility["id"])){
			return;
		}

		$event->cancel();
		try{
			$result = $this->getService()->activateUtilityItem($player, $event->getItem(), (string) $utility["id"]);
		}catch(\InvalidArgumentException|\RuntimeException $e){
			$player->sendMessage(TextFormat::colorize("&c" . $e->getMessage()));
			return;
		}

		$inventory = $player->getInventory();
		$slot = $inventory->getHeldItemIndex();
		$stack = $inventory->getItem($slot);
		$stackData = $this->getService()->extractUtilityItem($stack);
		if($stackData !== null && (string) $stackData["id"] === (string) $utility["id"]){
			$updatedItem = $result["updated_item"] ?? null;
			if($updatedItem instanceof Item){
				$updatedItem->setCount($stack->getCount());
				$inventory->setItem($slot, $updatedItem);
			}else{
				$consume = (bool) ($result["consume"] ?? true);
				if($consume){
					if($stack->getCount() <= 1){
						$inventory->setItem($slot, VanillaItems::AIR());
					}else{
						$stack->setCount($stack->getCount() - 1);
						$inventory->setItem($slot, $stack);
					}
				}
			}
		}

		$player->sendMessage(TextFormat::colorize("&a" . (string) ($result["message"] ?? "Activated custom item.")));
	}

	public function onInventoryTransaction(InventoryTransactionEvent $event) : void{
		$source = $event->getTransaction()->getSource();
		if(!$source instanceof Player){
			return;
		}

		$specialAction = null;
		$targetAction = null;
		$specialKind = null;
		$specialData = null;
		foreach($event->getTransaction()->getActions() as $action){
			if(!$action instanceof SlotChangeAction){
				continue;
			}

			$sourceBook = $this->getService()->extractEnchantBook($action->getSourceItem());
			$targetBook = $this->getService()->extractEnchantBook($action->getTargetItem());
			$sourceUtility = $this->getService()->extractUtilityItem($action->getSourceItem());
			$targetUtility = $this->getService()->extractUtilityItem($action->getTargetItem());
			$sourceSpecial = $sourceBook ?? $sourceUtility;
			$targetSpecial = $targetBook ?? $targetUtility;
			if($sourceSpecial !== null && $targetSpecial === null && $specialAction === null){
				$specialAction = $action;
				$specialKind = $sourceBook !== null ? "book" : "utility";
				$specialData = $sourceSpecial;
			}
			if($sourceSpecial === null && $targetSpecial !== null && $targetAction === null){
				$targetAction = $action;
			}
		}

		if($specialAction === null || $targetAction === null || $specialKind === null || $specialData === null){
			return;
		}

		try{
			if($specialKind === "book"){
				$enchanted = $this->getService()->applyEnchantToItem($targetAction->getSourceItem(), (string) $specialData["id"], (int) $specialData["level"]);
				$reward = null;
				$message = (string) ($this->config["messages"]["book_drag_applied"] ?? "&aApplied enchant book via drag 'n drop.");
			}else{
				$result = $this->getService()->applyUtilityToItem($specialAction->getSourceItem(), $targetAction->getSourceItem());
				$enchanted = $result["item"];
				$reward = $result["reward"];
				$message = (string) $result["message"];
			}
		}catch(\InvalidArgumentException|\RuntimeException $e){
			$source->sendMessage(TextFormat::colorize("&c" . $e->getMessage()));
			return;
		}

		$event->cancel();
		$targetAction->getInventory()->setItem($targetAction->getSlot(), $enchanted);
		$specialStack = clone $specialAction->getSourceItem();
		if($specialStack->getCount() <= 1){
			$specialAction->getInventory()->setItem($specialAction->getSlot(), VanillaItems::AIR());
		}else{
			$specialStack->setCount($specialStack->getCount() - 1);
			$specialAction->getInventory()->setItem($specialAction->getSlot(), $specialStack);
		}
		if($reward instanceof Item){
			$leftovers = $source->getInventory()->addItem($reward);
			foreach($leftovers as $leftover){
				$source->getWorld()->dropItem($source->getPosition(), $leftover);
			}
		}

		$source->sendMessage(TextFormat::colorize("&a" . $message));
	}

	public function onBlockBreak(BlockBreakEvent $event) : void{
		$player = $event->getPlayer();
		$this->getService()->dispatchTrigger($player, EnchantTrigger::ON_BLOCK_BREAK, $player->getInventory()->getItemInHand(), [
			"trigger" => EnchantTrigger::ON_BLOCK_BREAK,
			"event" => $event,
		]);
	}

	public function onPlayerMove(PlayerMoveEvent $event) : void{
		$from = $event->getFrom();
		$to = $event->getTo();
		if($from->getFloorX() === $to->getFloorX() && $from->getFloorY() === $to->getFloorY() && $from->getFloorZ() === $to->getFloorZ()){
			return;
		}

		$player = $event->getPlayer();
		$key = strtolower($player->getName());
		$now = microtime(true);
		$next = $this->moveThrottle[$key] ?? 0.0;
		if($now < $next){
			return;
		}

		$this->moveThrottle[$key] = $now + max(0.1, (float) ($this->config["move_trigger_interval_seconds"] ?? 0.35));
		$armorItems = $this->getArmorItems($player);
		$this->getService()->dispatchTrigger($player, EnchantTrigger::ON_MOVE, $armorItems[3], [
			"trigger" => EnchantTrigger::ON_MOVE,
			"event" => $event,
		], [$armorItems[0], $armorItems[1], $armorItems[2]]);
	}

	public function getService() : EnchantService{
		return $this->service ?? throw new RuntimeException("Enchant service is not ready");
	}

	public function openMainGui(Player $player) : void{
		$menu = InvMenu::create(InvMenu::TYPE_CHEST);
		$menu->setName(TextFormat::colorize((string) ($this->config["gui"]["main_title"] ?? "&bEnchant Menu")));
		$inventory = $menu->getInventory();
		$inventory->setItem(11, VanillaItems::ENCHANTED_BOOK()->setCustomName(TextFormat::colorize((string) ($this->config["gui"]["books_name"] ?? "&dEnchant Books"))));
		$inventory->setItem(15, VanillaItems::NETHER_STAR()->setCustomName(TextFormat::colorize((string) ($this->config["gui"]["utility_name"] ?? "&bEnchant Utilities"))));
		$menu->setListener(function(InvMenuTransaction $transaction) use ($player) : InvMenuTransactionResult{
			$slot = $transaction->getAction()->getSlot();
			if($slot === 11){
				$this->openBookGui($player);
			}elseif($slot === 15){
				$this->openUtilityGui($player);
			}
			return $transaction->discard();
		});
		$menu->send($player);
	}

	public function openBookGui(Player $player) : void{
		$menu = InvMenu::create(InvMenu::TYPE_DOUBLE_CHEST);
		$menu->setName(TextFormat::colorize((string) ($this->config["gui"]["book_title"] ?? "&dEnchant Books")));
		$inventory = $menu->getInventory();
		$slot = 0;
		foreach($this->getService()->listDefinitions() as $definition){
			if($slot >= $inventory->getSize()){
				break;
			}
			$book = $this->getService()->createEnchantBook($definition->id(), $definition->maxLevel());
			$book->setLore(array_merge($book->getLore(), [TextFormat::RESET . TextFormat::colorize("&aClick to claim this book")]));
			$inventory->setItem($slot, $book);
			$slot++;
		}
		$menu->setListener(function(InvMenuTransaction $transaction) : InvMenuTransactionResult{
			$item = $transaction->getItemClicked();
			$data = $this->getService()->extractEnchantBook($item);
			if($data !== null){
				$book = $this->getService()->createEnchantBook((string) $data["id"], (int) $data["level"]);
				$leftovers = $transaction->getPlayer()->getInventory()->addItem($book);
				foreach($leftovers as $leftover){
					$transaction->getPlayer()->getWorld()->dropItem($transaction->getPlayer()->getPosition(), $leftover);
				}
				$transaction->getPlayer()->sendMessage(TextFormat::colorize(str_replace(["{id}", "{level}"], [(string) $data["id"], (string) $data["level"]], (string) ($this->config["messages"]["gui_book_claimed"] ?? "&aClaimed &f{id} {level}&a book."))));
			}
			return $transaction->discard();
		});
		$menu->send($player);
	}

	public function openUtilityGui(Player $player) : void{
		$menu = InvMenu::create(InvMenu::TYPE_CHEST);
		$menu->setName(TextFormat::colorize((string) ($this->config["gui"]["utility_title"] ?? "&bEnchant Utilities")));
		$inventory = $menu->getInventory();
		$slot = 0;
		foreach($this->getService()->listUtilityItemIds() as $id){
			if($slot >= $inventory->getSize()){
				break;
			}
			$item = $this->getService()->createUtilityItem($id);
			$item->setLore(array_merge($item->getLore(), [TextFormat::RESET . TextFormat::colorize("&aClick to claim this item")]));
			$inventory->setItem($slot, $item);
			$slot++;
		}
		$menu->setListener(function(InvMenuTransaction $transaction) : InvMenuTransactionResult{
			$item = $transaction->getItemClicked();
			$data = $this->getService()->extractUtilityItem($item);
			if($data !== null){
				$reward = $this->getService()->createUtilityItem((string) $data["id"]);
				$leftovers = $transaction->getPlayer()->getInventory()->addItem($reward);
				foreach($leftovers as $leftover){
					$transaction->getPlayer()->getWorld()->dropItem($transaction->getPlayer()->getPosition(), $leftover);
				}
				$transaction->getPlayer()->sendMessage(TextFormat::colorize(str_replace("{id}", (string) $data["id"], (string) ($this->config["messages"]["gui_utility_claimed"] ?? "&aClaimed utility item &f{id}&a."))));
			}
			return $transaction->discard();
		});
		$menu->send($player);
	}

	/**
	 * @return array{0: Item, 1: Item, 2: Item, 3: Item}
	 */
	private function getArmorItems(Player $player) : array{
		$armor = $player->getArmorInventory();
		return [
			$armor->getHelmet(),
			$armor->getChestplate(),
			$armor->getLeggings(),
			$armor->getBoots(),
		];
	}

	private function shouldDispatchArmorTick(Player $player) : bool{
		$regions = $this->getRegionsModule();
		if(!$regions->isPvpEnabledAt($player->getPosition())){
			return false;
		}

		$radius = max(1.0, (float) ($this->config["armor_tick_nearby_radius"] ?? 12.0));
		$radiusSquared = $radius * $radius;
		$origin = $player->getPosition();
		foreach($player->getWorld()->getPlayers() as $nearby){
			if($nearby->getId() === $player->getId()){
				continue;
			}

			if($origin->distanceSquared($nearby->getPosition()) > $radiusSquared){
				continue;
			}

			if($regions->isPvpEnabledAt($nearby->getPosition())){
				return true;
			}
		}

		return false;
	}

	private function getRegionsModule() : RegionsModule{
		$module = $this->getContext()->getManager()->get("regions");
		if(!$module instanceof RegionsModule){
			throw new RuntimeException("Regions module is not available");
		}

		return $module;
	}
}
