<?php

declare(strict_types=1);

namespace vision\module\status;

use vision\module\AbstractModule;
use vision\module\ModuleContext;

final class StatusModule extends AbstractModule{
	private bool $active = false;

	private int $bootCount = 0;

	private int $bootTime = 0;

	/**
	 * @var array<string, mixed>
	 */
	private array $config = [];

	protected function boot(ModuleContext $context) : void{
		$this->config = $context->getJsonResource("vision/modules/status.json");
		$this->bootCount++;
		$this->active = true;
		$this->bootTime = time();
	}

	public function onDisable() : void{
		$this->active = false;
	}

	public function isActive() : bool{
		return $this->active;
	}

	public function getBootCount() : int{
		return $this->bootCount;
	}

	public function getBootTime() : int{
		return $this->bootTime;
	}

	public function getUptimeSeconds() : int{
		if($this->bootTime === 0){
			return 0;
		}

		return max(0, time() - $this->bootTime);
	}

	public function getStatusLine() : string{
		$state = $this->active ? "online" : "offline";
		$template = (string) ($this->config["line"] ?? "Status: {state}, boots: {boots}, uptime: {uptime}s");
		return str_replace(
			["{state}", "{boots}", "{uptime}"],
			[$state, (string) $this->bootCount, (string) $this->getUptimeSeconds()],
			$template
		);
	}
}
