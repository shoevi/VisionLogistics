<?php

declare(strict_types=1);

namespace vision\module;

interface ModuleInterface{
	public function onLoad(ModuleContext $context) : void;

	public function onEnable() : void;

	public function onDisable() : void;
}
