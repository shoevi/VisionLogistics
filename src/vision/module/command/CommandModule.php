<?php

declare(strict_types=1);

namespace vision\module\command;

use pocketmine\command\Command;
use vision\module\AbstractModule;
use vision\module\ModuleContext;
use vision\command\VisionCommand;

final class CommandModule extends AbstractModule{
	private ?Command $visionCommand = null;

	/**
	 * @var array<string, mixed>
	 */
	private array $config = [];

	protected function boot(ModuleContext $context) : void{
		$this->config = $context->getJsonResource("vision/modules/command.json");
		$this->visionCommand = new VisionCommand($context, $this->config);
		$this->visionCommand->setPermission("vision.command.use");
		$context->getServer()->getCommandMap()->register("vision", $this->visionCommand);
		$context->getLogger()->info((string) ($this->config["messages"]["registered"] ?? "Registered /core command"));
	}

	public function onDisable() : void{
		if($this->visionCommand !== null){
			$this->visionCommand->unregister($this->getContext()->getServer()->getCommandMap());
			$this->visionCommand = null;
		}
	}
}
