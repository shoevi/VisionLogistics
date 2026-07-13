<?php

declare(strict_types=1);

namespace vision\module;

use InvalidArgumentException;
use pocketmine\scheduler\TaskScheduler;
use pocketmine\Server;
use vision\VisionEngine;
use function fclose;
use function file_get_contents;
use function fopen;
use function is_array;
use function is_resource;
use function json_decode;
use function stream_get_contents;

final class ModuleContext{
	public function __construct(
		private VisionEngine $plugin,
		private ModuleManager $manager
	){
	}

	public function getPlugin() : VisionEngine{
		return $this->plugin;
	}

	public function getManager() : ModuleManager{
		return $this->manager;
	}

	public function getServer() : Server{
		return $this->plugin->getServer();
	}

	public function getScheduler() : TaskScheduler{
		return $this->plugin->getScheduler();
	}

	public function getDataFolder() : string{
		return $this->plugin->getDataFolder();
	}

	public function getLogger() : \AttachableLogger{
		return $this->plugin->getLogger();
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getJsonResource(string $path) : array{
		$resource = $this->plugin->getResource($path);
		if($resource === null){
			throw new InvalidArgumentException("Missing Vision resource {$path}");
		}

		$contents = stream_get_contents($resource);
		fclose($resource);
		if($contents === false){
			throw new InvalidArgumentException("Unable to read Vision resource {$path}");
		}

		$decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
		if(!is_array($decoded)){
			throw new InvalidArgumentException("Vision resource {$path} must contain a JSON object");
		}

		return $decoded;
	}
}
