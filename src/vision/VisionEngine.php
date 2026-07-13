<?php

declare(strict_types=1);

namespace vision;

use pocketmine\plugin\PluginBase;
use vision\module\claim\ClaimModule;
use vision\module\ModuleManager;
use vision\module\chat\ChatModule;
use vision\module\customarmor\CustomArmorModule;
use vision\module\customitem\CustomItemModule;
use vision\module\crate\CrateModule;
use vision\module\enchant\EnchantModule;
use vision\module\faction\FactionModule;
use vision\module\community\CommunityModule;
use vision\module\rank\RankModule;
use vision\module\pulse\PulseModule;
use vision\module\regions\RegionsModule;
use vision\module\command\CommandModule;
use vision\module\store\StoreModule;
use vision\module\status\StatusModule;
use function implode;

final class VisionEngine extends PluginBase{
	private ModuleManager $moduleManager;

	protected function onLoad() : void{
		$this->moduleManager = new ModuleManager($this);
		$this->registerModules($this->moduleManager);
	}

	protected function onEnable() : void{
		$this->moduleManager->boot();
		$this->getLogger()->info("Module stack online: " . implode(", ", $this->moduleManager->getEnabledIds()));
	}

	protected function onDisable() : void{
		if(isset($this->moduleManager)){
			$this->getLogger()->info("Module stack shutting down");
			$this->moduleManager->shutdown();
		}
	}

	public function getModuleManager() : ModuleManager{
		return $this->moduleManager;
	}

	/**
	 * Load module definitions from the embedded manifest.
	 */
	protected function registerModules(ModuleManager $manager) : void{
		$manager->loadConfigurationResource("vision/module-config.json");

		if(!$manager->has("status")){
			$manager->registerClass("status", StatusModule::class);
		}

		if(!$manager->has("rank")){
			$manager->registerClass("rank", RankModule::class, ["status"]);
		}

		if(!$manager->has("faction")){
			$manager->registerClass("faction", FactionModule::class, ["status"]);
		}

		if(!$manager->has("claim")){
			$manager->registerClass("claim", ClaimModule::class, ["faction"]);
		}

		if(!$manager->has("regions")){
			$manager->registerClass("regions", RegionsModule::class, ["status"]);
		}

		if(!$manager->has("store")){
			$manager->registerClass("store", StoreModule::class, ["faction"]);
		}

		if(!$manager->has("community")){
			$manager->registerClass("community", CommunityModule::class, ["status", "rank", "faction", "store"]);
		}

		if(!$manager->has("crate")){
			$manager->registerClass("crate", CrateModule::class, ["status"]);
		}

		if(!$manager->has("command")){
			$manager->registerClass("command", CommandModule::class, ["status"]);
		}

		if(!$manager->has("pulse")){
			$manager->registerClass("pulse", PulseModule::class, ["status"]);
		}

		if(!$manager->has("chat")){
			$manager->registerClass("chat", ChatModule::class, ["rank"]);
		}

		if(!$manager->has("customitem")){
			$manager->registerClass("customitem", CustomItemModule::class, ["status"]);
		}

		if(!$manager->has("customarmor")){
			$manager->registerClass("customarmor", CustomArmorModule::class, ["customitem", "regions"]);
		}

		if(!$manager->has("enchant")){
			$manager->registerClass("enchant", EnchantModule::class, ["customitem", "customarmor", "regions"]);
		}
	}
}
