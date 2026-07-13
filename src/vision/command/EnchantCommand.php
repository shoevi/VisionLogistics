<?php

declare(strict_types=1);

namespace vision\command;

use InvalidArgumentException;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use RuntimeException;
use vision\module\enchant\EnchantModule;
use vision\module\enchant\types\EnchantRarity;
use vision\module\enchant\types\EnchantTrigger;
use vision\module\enchant\types\EnchantType;
use function array_filter;
use function array_shift;
use function count;
use function explode;
use function implode;
use function is_numeric;
use function str_contains;
use function str_starts_with;
use function strtolower;
use function trim;
use function usort;

final class EnchantCommand extends Command{
	public function __construct(
		private EnchantModule $module,
		private array $config
	){
		$labels = $this->config["labels"] ?? [];
		parent::__construct(
			(string) ($labels["name"] ?? "enchant"),
			(string) ($this->config["messages"]["description"] ?? "Manage advanced enchants"),
			(string) ($this->config["messages"]["usage"] ?? "/enchant help")
		);
		$this->setPermission("vision.enchant.use");
		$this->setAliases((array) ($labels["aliases"] ?? ["ce"]));
	}

	public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
		$subcommand = strtolower((string) (count($args) > 0 ? array_shift($args) : "help"));
		try{
			match($subcommand){
				"gui" => $this->handleGui($sender),
				"bookgui" => $this->handleBookGui($sender, $args),
				"itemgui", "utilitygui" => $this->handleUtilityGui($sender),
				"list" => $this->handleList($sender, $args),
				"inspect" => $this->handleInspect($sender),
				"procfx" => $this->handleProcFx($sender, $args),
				"book" => $this->handleBook($sender, $args),
				"apply" => $this->handleApply($sender, $args),
				"applybook" => $this->handleApplyBook($sender, $args),
				default => $this->sendHelp($sender),
			};
		}catch(InvalidArgumentException|RuntimeException $e){
			$sender->sendMessage(TextFormat::colorize("&c" . $e->getMessage()));
		}
	}

	private function handleGui(CommandSender $sender) : void{
		$this->module->openMainGui($this->requirePlayer($sender));
	}

	private function handleBookGui(CommandSender $sender, array $args) : void{
		$this->module->openBookGui($this->requirePlayer($sender));
	}

	private function handleUtilityGui(CommandSender $sender) : void{
		$this->module->openUtilityGui($this->requirePlayer($sender));
	}

	private function handleList(CommandSender $sender, array $args) : void{
		$definitions = $this->module->getService()->listDefinitions();
		if($definitions === []){
			throw new RuntimeException((string) ($this->config["messages"]["list_empty"] ?? "No enchants are configured"));
		}

		$queryTokens = [];
		$rarityFilter = null;
		$triggerFilter = null;
		$targetFilter = null;
		$sortMode = "id";
		foreach($args as $rawArg){
			$arg = strtolower(trim((string) $rawArg));
			if($arg === ""){
				continue;
			}
			if(str_starts_with($arg, "rarity=")){
				$rarityFilter = trim((string) explode("=", $arg, 2)[1]);
				continue;
			}
			if(str_starts_with($arg, "trigger=")){
				$triggerFilter = trim((string) explode("=", $arg, 2)[1]);
				continue;
			}
			if(str_starts_with($arg, "target=")){
				$targetFilter = trim((string) explode("=", $arg, 2)[1]);
				continue;
			}
			if(str_starts_with($arg, "sort=")){
				$sortMode = trim((string) explode("=", $arg, 2)[1]);
				continue;
			}

			$queryTokens[] = $arg;
		}

		$rarity = $rarityFilter !== null ? EnchantRarity::tryFrom($rarityFilter) : null;
		if($rarityFilter !== null && $rarity === null){
			throw new InvalidArgumentException((string) ($this->config["messages"]["list_usage"] ?? "Usage: /enchant list [query] [rarity=<simple|unique|elite|ultimate|legendary|cosmic>] [trigger=<on_hit|on_damaged|on_kill|on_projectile_hit|on_use|on_block_break|on_move|on_armor_tick>] [target=<armor|helmet|chestplate|leggings|boots|weapon|sword|axe|bow>] [sort=<id|rarity|max>]"));
		}
		$trigger = $triggerFilter !== null ? EnchantTrigger::tryFrom($triggerFilter) : null;
		if($triggerFilter !== null && $trigger === null){
			throw new InvalidArgumentException((string) ($this->config["messages"]["list_usage"] ?? "Usage: /enchant list [query] [rarity=<simple|unique|elite|ultimate|legendary|cosmic>] [trigger=<on_hit|on_damaged|on_kill|on_projectile_hit|on_use|on_block_break|on_move|on_armor_tick>] [target=<armor|helmet|chestplate|leggings|boots|weapon|sword|axe|bow>] [sort=<id|rarity|max>]"));
		}
		$query = implode(" ", $queryTokens);
		$definitions = array_values(array_filter($definitions, static function(EnchantType $definition) use ($query, $rarity, $trigger, $targetFilter) : bool{
			if($rarity !== null && $definition->rarity() !== $rarity){
				return false;
			}
			if($trigger !== null && !$definition->supportsTrigger($trigger)){
				return false;
			}
			if($targetFilter !== null){
				$targetMatched = false;
				foreach($definition->applicableTargets() as $target){
					if($target === $targetFilter){
						$targetMatched = true;
						break;
					}
				}
				if(!$targetMatched){
					return false;
				}
			}
			if($query === ""){
				return true;
			}

			$haystacks = [
				strtolower($definition->id()),
				strtolower(TextFormat::clean(TextFormat::colorize($definition->name()))),
				strtolower($definition->description()),
			];
			foreach($haystacks as $entry){
				if(str_contains($entry, $query)){
					return true;
				}
			}
			return false;
		}));

		switch($sortMode){
			case "rarity":
				usort($definitions, static function(EnchantType $a, EnchantType $b) : int{
					$rarityCmp = $b->rarity()->weight() <=> $a->rarity()->weight();
					if($rarityCmp !== 0){
						return $rarityCmp;
					}
					return $a->id() <=> $b->id();
				});
				break;
			case "max":
				usort($definitions, static function(EnchantType $a, EnchantType $b) : int{
					$maxCmp = $b->maxLevel() <=> $a->maxLevel();
					if($maxCmp !== 0){
						return $maxCmp;
					}
					return $a->id() <=> $b->id();
				});
				break;
			case "id":
			case "":
				break;
			default:
				throw new InvalidArgumentException((string) ($this->config["messages"]["list_usage"] ?? "Usage: /enchant list [query] [rarity=<simple|unique|elite|ultimate|legendary|cosmic>] [trigger=<on_hit|on_damaged|on_kill|on_projectile_hit|on_use|on_block_break|on_move|on_armor_tick>] [target=<armor|helmet|chestplate|leggings|boots|weapon|sword|axe|bow>] [sort=<id|rarity|max>]"));
		}

		if($definitions === []){
			throw new RuntimeException((string) ($this->config["messages"]["list_filtered_empty"] ?? "No enchants matched that filter set"));
		}

		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m-----------------------------")));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["list_title"] ?? "&b&lEnchants")));
		foreach($definitions as $definition){
			$triggers = implode(", ", array_map(static fn(EnchantTrigger $entry) : string => $entry->value, $definition->triggers()));
			$targets = implode(", ", $definition->applicableTargets());
			$sender->sendMessage(TextFormat::colorize(str_replace(
				["{id}", "{name}", "{max}", "{rarity}", "{triggers}", "{targets}"],
				[$definition->id(), $definition->name(), (string) $definition->maxLevel(), $definition->rarity()->label(), $triggers, $targets],
				(string) ($messages["list_line"] ?? "&7• &f{id} &8| &b{name} &8| &7{rarity} &8| &7Max: &f{max} &8| &7Triggers: &f{triggers} &8| &7Targets: &f{targets}")
			)));
		}
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m-----------------------------")));
	}

	private function handleInspect(CommandSender $sender) : void{
		$player = $this->requirePlayer($sender);
		$item = $player->getInventory()->getItemInHand();
		$lines = $this->module->getService()->describeAppliedEnchants($item);
		if($lines === []){
			$player->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["inspect_empty"] ?? "&7Held item has no custom enchants.")));
			return;
		}

		$player->sendMessage(TextFormat::colorize((string) ($this->config["messages"]["inspect_title"] ?? "&bHeld item enchants:")));
		foreach($lines as $line){
			$player->sendMessage(TextFormat::colorize("&7• &f" . $line));
		}
	}

	private function handleProcFx(CommandSender $sender, array $args) : void{
		$player = $this->requirePlayer($sender);
		$service = $this->module->getService();
		if(!$service->isGlobalProcFloatingTextEnabled()){
			throw new RuntimeException((string) ($this->config["messages"]["procfx_disabled"] ?? "Proc floating text is disabled globally."));
		}

		$mode = strtolower((string) ($args[0] ?? "toggle"));
		$visible = $service->isProcFloatingTextVisible($player);
		if($mode === "toggle"){
			$visible = !$visible;
			$service->setProcFloatingTextVisible($player, $visible);
		}elseif($mode === "on"){
			$visible = true;
			$service->setProcFloatingTextVisible($player, true);
		}elseif($mode === "off"){
			$visible = false;
			$service->setProcFloatingTextVisible($player, false);
		}elseif($mode !== "status"){
			throw new InvalidArgumentException((string) ($this->config["messages"]["procfx_usage"] ?? "Usage: /enchant procfx <on|off|toggle|status>"));
		}

		$key = $visible ? "procfx_on" : "procfx_off";
		if($mode === "status"){
			$key = "procfx_status";
		}
		$template = (string) ($this->config["messages"][$key] ?? ($visible ? "&aProc floating text is now enabled for you." : "&eProc floating text is now hidden for you."));
		$state = $visible ? "on" : "off";
		$player->sendMessage(TextFormat::colorize(str_replace("{state}", $state, $template)));
	}

	private function handleBook(CommandSender $sender, array $args) : void{
		if(!$sender->hasPermission("vision.enchant.admin")){
			throw new RuntimeException((string) ($this->config["messages"]["admin_only"] ?? "You do not have permission to create enchant books"));
		}

		$id = strtolower((string) ($args[0] ?? ""));
		$levelRaw = (string) ($args[1] ?? "1");
		$targetName = (string) ($args[2] ?? "");
		if($id === "" || !is_numeric($levelRaw)){
			throw new InvalidArgumentException((string) ($this->config["messages"]["book_usage"] ?? "Usage: /enchant book <id> <level> [player]"));
		}

		$target = null;
		if($targetName !== ""){
			$target = $sender->getServer()->getPlayerExact($targetName);
			if(!$target instanceof Player){
				throw new RuntimeException((string) ($this->config["messages"]["target_offline"] ?? "That player must be online"));
			}
		}elseif($sender instanceof Player){
			$target = $sender;
		}else{
			throw new InvalidArgumentException((string) ($this->config["messages"]["book_usage"] ?? "Usage: /enchant book <id> <level> [player]"));
		}

		$book = $this->module->getService()->createEnchantBook($id, (int) $levelRaw);
		$leftovers = $target->getInventory()->addItem($book);
		foreach($leftovers as $leftover){
			$target->getWorld()->dropItem($target->getPosition(), $leftover);
		}

		$targetName = $target->getName();
		$sender->sendMessage(TextFormat::colorize(str_replace(
			["{id}", "{level}", "{player}"],
			[$id, (string) (int) $levelRaw, $targetName],
			(string) ($this->config["messages"]["book_given_sender"] ?? "&a✓ &fTransferred &d{id}&f Tier {level} grimoire to &6{player}")
		)));
		if($target !== $sender){
			$target->sendMessage(TextFormat::colorize(str_replace(
				["{id}", "{level}", "{player}"],
				[$id, (string) (int) $levelRaw, $sender->getName()],
				(string) ($this->config["messages"]["book_given_target"] ?? "&a✓ &fReceived &d{id}&f Tier {level} grimoire from &6{player}")
			)));
		}
	}

	private function handleApply(CommandSender $sender, array $args) : void{
		$player = $this->requirePlayer($sender);
		if(!$player->hasPermission("vision.enchant.admin")){
			throw new RuntimeException((string) ($this->config["messages"]["admin_only"] ?? "You do not have permission to apply enchants"));
		}

		$id = strtolower((string) ($args[0] ?? ""));
		$levelRaw = (string) ($args[1] ?? "1");
		if($id === "" || !is_numeric($levelRaw)){
			throw new InvalidArgumentException((string) ($this->config["messages"]["apply_usage"] ?? "Usage: /enchant apply <id> <level>"));
		}

		$inventory = $player->getInventory();
		$slot = $inventory->getHeldItemIndex();
		$item = $inventory->getItemInHand();
		$item = $this->module->getService()->applyEnchantToItem($item, $id, (int) $levelRaw);
		$inventory->setItem($slot, $item);

		$player->sendMessage(TextFormat::colorize(str_replace(
			["{id}", "{level}"],
			[$id, (string) (int) $levelRaw],
			(string) ($this->config["messages"]["apply_done"] ?? "&aApplied &f{id} {level}&a to your held item.")
		)));
	}

	private function handleApplyBook(CommandSender $sender, array $args) : void{
		$player = $this->requirePlayer($sender);
		if(!$player->hasPermission("vision.enchant.admin")){
			throw new RuntimeException((string) ($this->config["messages"]["admin_only"] ?? "You do not have permission to apply enchant books"));
		}

		$id = strtolower((string) ($args[0] ?? ""));
		$levelRaw = (string) ($args[1] ?? "1");
		if($id === "" || !is_numeric($levelRaw)){
			throw new InvalidArgumentException((string) ($this->config["messages"]["applybook_usage"] ?? "Usage: /enchant applybook <id> <level>"));
		}

		$inventory = $player->getInventory();
		$slot = $inventory->getHeldItemIndex();
		$item = $inventory->getItemInHand();
		$book = $this->module->getService()->createEnchantBook($id, (int) $levelRaw);
		$item = $this->module->getService()->applyBookToItem($book, $item);
		$inventory->setItem($slot, $item);
		$player->sendMessage(TextFormat::colorize(str_replace(
			["{id}", "{level}"],
			[$id, (string) (int) $levelRaw],
			(string) ($this->config["messages"]["applybook_done"] ?? "&aApplied &f{id} {level}&a book to your held item.")
		)));
	}

	private function sendHelp(CommandSender $sender) : void{
		$messages = $this->config["messages"] ?? [];
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m-----------------------------")));
		$sender->sendMessage(TextFormat::colorize((string) ($messages["help_title"] ?? "&b&lEnchant Commands")));
		foreach((array) ($this->config["help_lines"] ?? ["&7/enchant gui", "&7/enchant bookgui", "&7/enchant itemgui", "&7/enchant list [filters]", "&7/enchant inspect", "&7/enchant procfx <on|off|toggle|status>", "&7/enchant book <id> <level> [player]", "&7/enchant apply <id> <level>", "&7/enchant applybook <id> <level>"]) as $line){
			$sender->sendMessage(TextFormat::colorize((string) $line));
		}
		$sender->sendMessage(TextFormat::colorize((string) ($messages["divider"] ?? "&8&m-----------------------------")));
	}

	private function requirePlayer(CommandSender $sender) : Player{
		if(!$sender instanceof Player){
			throw new RuntimeException((string) ($this->config["messages"]["player_only"] ?? "Only players can use this command"));
		}

		return $sender;
	}
}
