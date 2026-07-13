<?php

declare(strict_types=1);

namespace vision\module\crate;

use muqsit\invmenu\InvMenu;
use muqsit\invmenu\InvMenuHandler;
use muqsit\invmenu\transaction\InvMenuTransaction;
use muqsit\invmenu\transaction\InvMenuTransactionResult;
use pocketmine\command\Command;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerMissSwingEvent;
use pocketmine\inventory\Inventory;
use pocketmine\item\Item;
use pocketmine\item\LegacyStringToItemParser;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use RuntimeException;
use Throwable;
use vision\command\CrateCommand;
use vision\module\AbstractModule;
use vision\module\ModuleContext;
use function array_keys;
use function file_get_contents;
use function file_put_contents;
use function in_array;
use function is_dir;
use function is_array;
use function is_string;
use function json_decode;
use function json_encode;
use function max;
use function min;
use function mkdir;
use function rtrim;
use function strtolower;
use function trim;
use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const LOCK_EX;

final class CrateModule extends AbstractModule implements Listener{
	private const SECTION_ALIASES = [
		"lootboxes" => ["lootboxes", "lootbox", "lb", "loot"],
		"space_chests" => ["space_chests", "spacechests", "space_chest", "spacechest", "space", "chests", "chest"],
		"monthly_crates" => ["monthly_crates", "monthlycrates", "monthly_crate", "monthlycrate", "monthly", "cosmic", "crates", "crate"],
	];
	private const ITEM_TAG_SECTION = "vision_crate_section";
	private const ITEM_TAG_ID = "vision_crate_id";

	private ?Command $command = null;
	private string $storagePath = "";

	/**
	 * @var array<string, mixed>
	 */
	private array $config = [];

	/**
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	private array $entriesBySection = [];

	protected function boot(ModuleContext $context) : void{
		$this->storagePath = rtrim($context->getDataFolder(), "\\/") . DIRECTORY_SEPARATOR . "data" . DIRECTORY_SEPARATOR . "crate.json";
		$this->loadConfig($context);

		$this->command = new CrateCommand($this, $this->config);
		$this->command->setPermission("vision.crate.use");
		$context->getServer()->getCommandMap()->register("vision", $this->command);
		$context->getLogger()->info((string) ($this->config["messages"]["ready"] ?? "Crate module ready"));
	}

	public function onDisable() : void{
		if($this->command !== null){
			$this->command->unregister($this->getContext()->getServer()->getCommandMap());
			$this->command = null;
		}
	}

	/**
	 * @return list<string>
	 */
	public function getEntryIds(string $section) : array{
		$normalized = $this->normalizeSection($section);
		return array_keys($this->entriesBySection[$normalized] ?? []);
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getEntry(string $section, string $id) : ?array{
		$normalized = $this->normalizeSection($section);
		$normalizedId = strtolower(trim($id));
		if($normalizedId === ""){
			return null;
		}

		return $this->entriesBySection[$normalized][$normalizedId] ?? null;
	}

	/**
	 * @return array{section: string, entry: array<string, mixed>, id: string}|null
	 */
	public function findEntryById(string $id) : ?array{
		$normalizedId = strtolower(trim($id));
		if($normalizedId === ""){
			return null;
		}

		foreach($this->entriesBySection as $section => $entries){
			$entry = $entries[$normalizedId] ?? null;
			if($entry !== null){
				return [
					"section" => $section,
					"entry" => $entry,
					"id" => $normalizedId,
				];
			}
		}

		return null;
	}

	/**
	 * @return list<string>
	 */
	public function getSections() : array{
		return array_keys(self::SECTION_ALIASES);
	}

	public function normalizeSection(string $section) : string{
		$needle = strtolower(trim($section));
		if($needle === ""){
			return "monthly_crates";
		}

		foreach(self::SECTION_ALIASES as $canonical => $aliases){
			if(in_array($needle, $aliases, true)){
				return $canonical;
			}
		}

		return "monthly_crates";
	}

	public function isSectionAlias(string $value) : bool{
		$needle = strtolower(trim($value));
		if($needle === ""){
			return false;
		}

		foreach(self::SECTION_ALIASES as $aliases){
			if(in_array($needle, $aliases, true)){
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<string, mixed> $entry
	 */
	public function openEntryInventory(Player $player, string $section, string $id, array $entry) : void{
		if(!InvMenuHandler::isRegistered()){
			InvMenuHandler::register($this->getContext()->getPlugin());
		}

		$menu = InvMenu::create(InvMenu::TYPE_DOUBLE_CHEST);
		$title = (string) ($entry["display"] ?? "&b&lCrate Preview");
		$menu->setName(TextFormat::colorize($title));
		$menu->setListener(static function(InvMenuTransaction $transaction) : InvMenuTransactionResult{
			return $transaction->discard();
		});

		$inventory = $menu->getInventory();
		$meta = VanillaItems::NETHER_STAR();
		$meta->setCustomName(TextFormat::colorize("&b&lCrate Preview"));
		$meta->setLore([
			TextFormat::colorize("&7ID: &f" . $id),
			TextFormat::colorize("&7Section: &f" . $this->sectionLabel($section)),
			TextFormat::colorize("&7Guaranteed items: &f" . max(0, (int) ($entry["guaranteed_total_items"] ?? 0))),
		]);
		$inventory->setItem(4, $meta);

		$slot = 9;
		$slot = $this->appendCategoryItems($inventory, $slot, "&b&lADMIN ITEMS", (array) ($entry["admin_items"] ?? []));
		$slot = $this->appendCategoryItems($inventory, $slot, "&e&lCOSMETIC ITEMS", (array) ($entry["cosmetic_items"] ?? []));
		$slot = $this->appendCategoryItems($inventory, $slot, "&6&lTREASURE ITEMS", $this->getEditableItemsForEntry($entry));
		$this->appendCategoryItems($inventory, $slot, "&b&lBONUS ITEMS", (array) ($entry["bonus_items"] ?? []));

		$menu->send($player, TextFormat::colorize($title));
	}

	public function onPlayerInteract(PlayerInteractEvent $event) : void{
		$action = $event->getAction();
		if($action !== PlayerInteractEvent::LEFT_CLICK_BLOCK){
			return;
		}

		if(!$this->tryOpenFromItem($event->getPlayer(), $event->getItem())){
			return;
		}

		$event->cancel();
		$event->setUseItem(false);
		$event->setUseBlock(false);
	}

	public function onPlayerMissSwing(PlayerMissSwingEvent $event) : void{
		$item = $event->getPlayer()->getInventory()->getItemInHand();
		if(!$this->tryOpenFromItem($event->getPlayer(), $item)){
			return;
		}

		$event->cancel();
	}

	public function giveCrateItem(Player $target, string $section, string $id, int $amount = 1) : int{
		$entry = $this->getEntry($section, $id);
		if($entry === null){
			throw new RuntimeException("Unknown crate entry id: {$id}");
		}

		if($amount < 1){
			throw new RuntimeException("Amount must be at least 1");
		}

		$given = 0;
		$remaining = $amount;
		$prototype = $this->createCrateItem($section, $id, $entry);
		$maxStack = max(1, $prototype->getMaxStackSize());
		while($remaining > 0){
			$stackAmount = min($remaining, $maxStack);
			$item = $this->createCrateItem($section, $id, $entry, $stackAmount);
			$leftovers = $target->getInventory()->addItem($item);
			if($leftovers !== []){
				foreach($leftovers as $leftover){
					$target->getWorld()->dropItem($target->getPosition(), $leftover);
				}
			}

			$given += $stackAmount;
			$remaining -= $stackAmount;
		}

		return $given;
	}

	/**
	 * @param array<string, mixed> $entry
	 */
	public function createCrateItem(string $section, string $id, array $entry, int $amount = 1) : Item{
		$material = strtolower(trim((string) ($entry["item_material"] ?? "chest")));
		$item = StringToItemParser::getInstance()->parse($material);
		if($item === null){
			try{
				$item = LegacyStringToItemParser::getInstance()->parse($material);
			}catch(Throwable $e){
				throw new RuntimeException("Unsupported crate item material '{$material}'", 0, $e);
			}
		}

		if($item === null || $item->isNull()){
			throw new RuntimeException("Unsupported crate item material '{$material}'");
		}

		$item->setCount(max(1, $amount));
		$item->setCustomName(TextFormat::colorize((string) ($entry["display"] ?? "&b&lCrate")));
		$lore = [
			TextFormat::colorize("&7Category: &f" . $this->sectionLabel($section)),
			TextFormat::colorize("&7ID: &f" . $id),
			TextFormat::colorize("&eLeft-click to open"),
		];
		$description = trim((string) ($entry["description"] ?? ""));
		if($description !== ""){
			$lore[] = TextFormat::colorize("&7" . $description);
		}
		$item->setLore($lore);

		$nbt = $item->getNamedTag();
		$nbt->setString(self::ITEM_TAG_SECTION, $section);
		$nbt->setString(self::ITEM_TAG_ID, $id);
		$item->setNamedTag($nbt);
		return $item;
	}

	/**
	 * @param array<string, mixed> $entry
	 */
	public function openEditInventory(Player $player, string $section, string $id, array $entry) : void{
		if(!InvMenuHandler::isRegistered()){
			InvMenuHandler::register($this->getContext()->getPlugin());
		}

		$menu = InvMenu::create(InvMenu::TYPE_DOUBLE_CHEST);
		$menu->setName(TextFormat::colorize("&d&lEdit Crate &8| &f" . $id));
		$menu->setListener(static function(InvMenuTransaction $transaction) : InvMenuTransactionResult{
			return $transaction->continue();
		});

		$inventory = $menu->getInventory();
		$slot = 0;
		foreach($this->getEditableItemsForEntry($entry) as $line){
			if($slot >= $inventory->getSize()){
				break;
			}

			$item = VanillaItems::PAPER();
			$item->setCustomName(TextFormat::colorize("&f" . $line));
			$inventory->setItem($slot, $item);
			$slot++;
		}

		$menu->setInventoryCloseListener(function(Player $viewer, Inventory $closedInventory) use ($section, $id) : void{
			$items = [];
			foreach($closedInventory->getContents() as $item){
				if($item->isNull()){
					continue;
				}
				$items[] = $this->toEditableLine($item);
			}

			$this->saveEditedItems($section, $id, $items);
			$viewer->sendMessage(TextFormat::colorize("&aSaved crate inventory for &f{$id}&a (" . (string) count($items) . " items)."));
		});

		$menu->send($player, TextFormat::colorize("&d&lEdit Crate &8| &f" . $id));
	}

	/**
	 * @param array<int, mixed> $items
	 */
	private function appendCategoryItems(Inventory $inventory, int $slot, string $heading, array $items) : int{
		$size = $inventory->getSize();
		if($slot >= $size){
			return $slot;
		}

		$titleItem = VanillaItems::CHERRY_HANGING_SIGN();
		$titleItem->setCustomName(TextFormat::colorize($heading));
		$inventory->setItem($slot, $titleItem);
		$slot++;

		foreach($items as $line){
			if($slot >= $size){
				break;
			}

			if(!is_string($line)){
				continue;
			}

			$line = trim($line);
			if($line === ""){
				continue;
			}

			$item = VanillaItems::PAPER();
			$item->setCustomName(TextFormat::colorize("&f" . $line));
			$inventory->setItem($slot, $item);
			$slot++;
		}

		return $slot;
	}

	private function sectionLabel(string $section) : string{
		return match($section){
			"lootboxes" => "Lootboxes",
			"space_chests" => "Space Chests",
			"monthly_crates" => "Monthly Crates",
			default => "Monthly Crates",
		};
	}

	private function tryOpenFromItem(Player $player, Item $item) : bool{
		$section = strtolower(trim($item->getNamedTag()->getString(self::ITEM_TAG_SECTION, "")));
		$id = strtolower(trim($item->getNamedTag()->getString(self::ITEM_TAG_ID, "")));
		if($section === "" || $id === ""){
			return false;
		}

		$entry = $this->getEntry($section, $id);
		if($entry === null){
			return false;
		}

		$this->openEntryInventory($player, $section, $id, $entry);
		return true;
	}

	/**
	 * @param array<string, mixed> $entry
	 * @return list<string>
	 */
	private function getEditableItemsForEntry(array $entry) : array{
		$saved = [];
		foreach((array) ($entry["inventory_items"] ?? []) as $line){
			if(is_string($line) && trim($line) !== ""){
				$saved[] = trim($line);
			}
		}
		if($saved !== []){
			return $saved;
		}

		$legacy = [];
		foreach((array) ($entry["treasure_items"] ?? []) as $line){
			if(is_string($line) && trim($line) !== ""){
				$legacy[] = trim($line);
			}
		}
		return $legacy;
	}

	private function toEditableLine(Item $item) : string{
		$name = trim($item->getCustomName());
		if($name === ""){
			$name = $item->getVanillaName();
		}
		return $item->getCount() . "x " . $name;
	}

	/**
	 * @param list<string> $lines
	 */
	private function saveEditedItems(string $section, string $id, array $lines) : void{
		$normalizedSection = $this->normalizeSection($section);
		$normalizedId = strtolower(trim($id));
		$entry = $this->entriesBySection[$normalizedSection][$normalizedId] ?? null;
		if($entry === null){
			return;
		}

		$entry["inventory_items"] = $lines;
		$this->entriesBySection[$normalizedSection][$normalizedId] = $entry;

		$updated = [];
		foreach((array) ($this->config[$normalizedSection] ?? []) as $rawEntry){
			if(!is_array($rawEntry)){
				continue;
			}

			$rawId = strtolower(trim((string) ($rawEntry["id"] ?? "")));
			if($rawId === $normalizedId){
				$rawEntry["inventory_items"] = $lines;
			}
			$updated[] = $rawEntry;
		}
		$this->config[$normalizedSection] = $updated;
		$this->saveConfig();
	}

	private function loadConfig(ModuleContext $context) : void{
		$resourceConfig = $context->getJsonResource("vision/modules/crate.json");

		$directory = rtrim($context->getDataFolder(), "\\/") . DIRECTORY_SEPARATOR . "data";
		if(!is_dir($directory)){
			mkdir($directory, 0777, true);
		}

		if(!is_file($this->storagePath)){
			$this->config = $resourceConfig;
			$this->saveConfig();
		}else{
			$contents = file_get_contents($this->storagePath);
			if($contents === false){
				throw new RuntimeException("Unable to read crate data file");
			}
			$decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
			$this->config = is_array($decoded) ? $decoded : $resourceConfig;
		}

		$this->entriesBySection = [];
		foreach(array_keys(self::SECTION_ALIASES) as $section){
			$this->entriesBySection[$section] = $this->indexEntries((array) ($this->config[$section] ?? []));
		}
	}

	private function saveConfig() : void{
		$encoded = json_encode($this->config, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
		file_put_contents($this->storagePath, $encoded . "\n", LOCK_EX);
	}

	/**
	 * @param array<int, mixed> $entries
	 * @return array<string, array<string, mixed>>
	 */
	private function indexEntries(array $entries) : array{
		$indexed = [];
		foreach($entries as $entry){
			if(!is_array($entry)){
				continue;
			}

			$id = strtolower(trim((string) ($entry["id"] ?? "")));
			if($id === ""){
				continue;
			}

			$entry["id"] = $id;
			$indexed[$id] = $entry;
		}

		return $indexed;
	}
}
