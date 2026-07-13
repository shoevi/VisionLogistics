<?php

declare(strict_types=1);

namespace vision\module;

use LogicException;

abstract class AbstractModule implements ModuleInterface{
	private ?ModuleContext $context = null;

	final public function onLoad(ModuleContext $context) : void{
		$this->context = $context;
		$this->boot($context);
	}

	protected function boot(ModuleContext $context) : void{
	}

	final protected function getContext() : ModuleContext{
		if($this->context === null){
			throw new LogicException("Module context is not available yet");
		}

		return $this->context;
	}

	public function onEnable() : void{
	}

	public function onDisable() : void{
	}
}
