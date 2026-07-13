<?php

declare(strict_types=1);

namespace vision\module;

use Closure;
use InvalidArgumentException;
use function array_map;
use function array_unique;
use function array_values;
use function trim;

final class ModuleDefinition{
	/**
	 * @param list<string> $dependencies
	 */
	public function __construct(
		private string $id,
		private Closure $factory,
		private array $dependencies = [],
		private bool $enabledByDefault = true
	){
		$this->id = trim($id);
		if($this->id === ""){
			throw new InvalidArgumentException("Module id cannot be empty");
		}

		$this->dependencies = array_values(array_unique(array_map(static fn(string $dependency) : string => trim($dependency), $dependencies)));
	}

	public function getId() : string{
		return $this->id;
	}

	/**
	 * @return list<string>
	 */
	public function getDependencies() : array{
		return $this->dependencies;
	}

	public function isEnabledByDefault() : bool{
		return $this->enabledByDefault;
	}

	public function create(ModuleContext $context) : ModuleInterface{
		$module = ($this->factory)($context);
		if(!$module instanceof ModuleInterface){
			throw new InvalidArgumentException("Module factory for {$this->id} must return a ModuleInterface");
		}

		return $module;
	}
}
