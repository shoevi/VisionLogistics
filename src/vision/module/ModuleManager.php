<?php

declare(strict_types=1);

namespace vision\module;

use Closure;
use InvalidArgumentException;
use LogicException;
use pocketmine\event\HandlerListManager;
use pocketmine\event\Listener;
use RuntimeException;
use function array_filter;
use function array_keys;
use function array_merge;
use function array_unique;
use function count;
use function file_get_contents;
use function in_array;
use function implode;
use function is_array;
use function is_bool;
use function is_file;
use function is_string;
use function is_subclass_of;
use function json_decode;
use function trim;

final class ModuleManager{
	/**
	 * @var array<string, ModuleDefinition>
	 */
	private array $definitions = [];

	/**
	 * @var array<string, ModuleInterface>
	 */
	private array $instances = [];

	/**
	 * @var array<string, list<string>>
	 */
	private array $dependents = [];

	/**
	 * @var list<string>
	 */
	private array $activationOrder = [];

	/**
	 * @var list<string>|null
	 */
	private ?array $bootTargets = null;

	private bool $hasExplicitBootTargets = false;

	private ModuleContext $context;

	public function __construct(
		private \vision\VisionEngine $plugin
	){
		$this->context = new ModuleContext($plugin, $this);
	}

	/**
	 * @param list<string> $dependencies
	 */
	public function register(string $id, callable $factory, array $dependencies = [], bool $enabledByDefault = true) : void{
		$id = trim($id);
		if($id === ""){
			throw new InvalidArgumentException("Module id cannot be empty");
		}

		if(isset($this->definitions[$id])){
			throw new InvalidArgumentException("Module {$id} is already registered");
		}

		$definition = new ModuleDefinition($id, Closure::fromCallable($factory), $dependencies, $enabledByDefault);
		$this->definitions[$id] = $definition;

		foreach($definition->getDependencies() as $dependencyId){
			$this->dependents[$dependencyId] ??= [];
			$this->dependents[$dependencyId][] = $id;
		}
	}

	/**
	 * @param list<string> $dependencies
	 */
	public function registerClass(string $id, string $className, array $dependencies = [], bool $enabledByDefault = true) : void{
		if(!is_subclass_of($className, ModuleInterface::class)){
			throw new InvalidArgumentException($className . " must implement " . ModuleInterface::class);
		}

		$this->register(
			$id,
			static fn(ModuleContext $context) : ModuleInterface => new $className(),
			$dependencies,
			$enabledByDefault
		);
	}

	public function loadConfigurationFile(string $path) : void{
		if(!is_file($path)){
			return;
		}

		$contents = file_get_contents($path);
		if($contents === false){
			throw new RuntimeException("Unable to read module configuration from {$path}");
		}

		$this->applyDecodedConfiguration($contents, "file", $path);
	}

	public function loadConfigurationResource(string $path) : void{
		$resource = $this->plugin->getResource($path);
		if($resource === null){
			return;
		}

		$contents = stream_get_contents($resource);
		fclose($resource);
		if($contents === false){
			throw new RuntimeException("Unable to read module configuration resource from {$path}");
		}

		$this->applyDecodedConfiguration($contents, "resource", $path);
	}

	/**
	 * @throws \JsonException
	 */
	private function applyDecodedConfiguration(string $contents, string $sourceType, string $sourcePath) : void{
		$decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
		if(!is_array($decoded)){
			throw new InvalidArgumentException("Module configuration from {$sourceType} {$sourcePath} must be a JSON object");
		}

		if(isset($decoded["manager"])){
			if(!is_array($decoded["manager"])){
				throw new InvalidArgumentException("Module configuration field manager must be an object");
			}
			$this->applyManagerConfiguration($decoded["manager"]);
		}

		if(isset($decoded["modules"])){
			if(!is_array($decoded["modules"])){
				throw new InvalidArgumentException("Module configuration field modules must be an array");
			}

			foreach($decoded["modules"] as $moduleConfig){
				if(!is_array($moduleConfig)){
					throw new InvalidArgumentException("Each module entry must be an object");
				}
				$this->registerConfiguredModule($moduleConfig);
			}
		}
	}

	/**
	 * Boot all default modules, or a caller-provided list.
	 *
	 * @param list<string>|null $moduleIds
	 */
	public function boot(?array $moduleIds = null) : void{
		$targets = $moduleIds;
		if($targets === null){
			if($this->hasExplicitBootTargets){
				$targets = $this->bootTargets ?? [];
			}else{
				$targets = array_keys(array_filter(
					$this->definitions,
					static fn(ModuleDefinition $definition) : bool => $definition->isEnabledByDefault()
				));
			}
		}

		foreach(array_unique($targets) as $moduleId){
			$this->enable($moduleId);
		}
	}

	/**
	 * @param list<string> $stack
	 */
	public function enable(string $id, array $stack = []) : ModuleInterface{
		$id = trim($id);
		if(isset($this->instances[$id])){
			return $this->instances[$id];
		}

		$definition = $this->definitions[$id] ?? null;
		if($definition === null){
			throw new InvalidArgumentException("Unknown module {$id}");
		}

		if(in_array($id, $stack, true)){
			throw new LogicException("Circular module dependency detected: " . implode(" -> ", array_merge($stack, [$id])));
		}

		$stack[] = $id;
		foreach($definition->getDependencies() as $dependencyId){
			$this->enable($dependencyId, $stack);
		}

		$module = $definition->create($this->context);
		$module->onLoad($this->context);
		$module->onEnable();

		if($module instanceof Listener){
			$this->plugin->getServer()->getPluginManager()->registerEvents($module, $this->plugin);
		}

		$this->instances[$id] = $module;
		$this->activationOrder[] = $id;

		return $module;
	}

	public function disable(string $id) : void{
		$id = trim($id);
		if(!isset($this->instances[$id])){
			return;
		}

		foreach($this->dependents[$id] ?? [] as $dependentId){
			if(isset($this->instances[$dependentId])){
				$this->disable($dependentId);
			}
		}

		$module = $this->instances[$id];
		if($module instanceof Listener){
			HandlerListManager::global()->unregisterAll($module);
		}

		$module->onDisable();

		unset($this->instances[$id]);
		$this->removeFromActivationOrder($id);
	}

	public function shutdown() : void{
		for($index = count($this->activationOrder) - 1; $index >= 0; --$index){
			$moduleId = $this->activationOrder[$index];
			if(isset($this->instances[$moduleId])){
				$this->disable($moduleId);
			}
		}
	}

	public function get(string $id) : ?ModuleInterface{
		$id = trim($id);
		return $this->instances[$id] ?? null;
	}

	public function has(string $id) : bool{
		return isset($this->definitions[trim($id)]);
	}

	public function isEnabled(string $id) : bool{
		return isset($this->instances[trim($id)]);
	}

	/**
	 * @return list<string>
	 */
	public function getRegisteredIds() : array{
		return array_keys($this->definitions);
	}

	/**
	 * @return list<string>
	 */
	public function getEnabledIds() : array{
		return $this->activationOrder;
	}

	/**
	 * @param array<string, mixed> $managerConfig
	 */
	private function applyManagerConfiguration(array $managerConfig) : void{
		if(array_key_exists("boot_modules", $managerConfig)){
			$this->bootTargets = $this->parseStringList($managerConfig["boot_modules"], "manager.boot_modules");
			$this->hasExplicitBootTargets = true;
		}
	}

	/**
	 * @param array<string, mixed> $moduleConfig
	 */
	private function registerConfiguredModule(array $moduleConfig) : void{
		$id = $this->requireString($moduleConfig, "id", "modules[].id");
		$className = $this->requireString($moduleConfig, "class", "modules[{$id}].class");
		$dependencies = $this->parseStringList($moduleConfig["dependencies"] ?? [], "modules[{$id}].dependencies");

		$enabledByDefault = $moduleConfig["enabled"] ?? true;
		if(!is_bool($enabledByDefault)){
			throw new InvalidArgumentException("modules[{$id}].enabled must be a boolean");
		}

		$this->registerClass($id, $className, $dependencies, $enabledByDefault);
	}

	/**
	 * @param mixed $value
	 * @return list<string>
	 */
	private function parseStringList(mixed $value, string $fieldName) : array{
		if(!is_array($value)){
			throw new InvalidArgumentException("{$fieldName} must be an array of strings");
		}

		$values = [];
		foreach($value as $entry){
			if(!is_string($entry)){
				throw new InvalidArgumentException("{$fieldName} must contain only strings");
			}

			$entry = trim($entry);
			if($entry !== ""){
				$values[] = $entry;
			}
		}

		return array_values(array_unique($values));
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function requireString(array $data, string $key, string $fieldName) : string{
		if(!array_key_exists($key, $data) || !is_string($data[$key])){
			throw new InvalidArgumentException("{$fieldName} must be a string");
		}

		$value = trim($data[$key]);
		if($value === ""){
			throw new InvalidArgumentException("{$fieldName} cannot be empty");
		}

		return $value;
	}

	private function removeFromActivationOrder(string $id) : void{
		$filtered = [];
		foreach($this->activationOrder as $activeId){
			if($activeId !== $id){
				$filtered[] = $activeId;
			}
		}

		$this->activationOrder = $filtered;
	}
}
