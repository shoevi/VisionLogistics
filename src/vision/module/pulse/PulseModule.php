<?php

declare(strict_types=1);

namespace vision\module\pulse;

use pocketmine\scheduler\ClosureTask;
use pocketmine\scheduler\TaskHandler;
use pocketmine\utils\TextFormat;
use vision\module\AbstractModule;
use vision\module\ModuleContext;
use vision\module\status\StatusModule;
use function array_filter;
use function array_values;
use function count;
use function is_string;

final class PulseModule extends AbstractModule{
	private ?TaskHandler $taskHandler = null;

	private int $tipIndex = 0;

	/**
	 * @var array<string, mixed>
	 */
	private array $config = [];

	/**
	 * @var list<string>
	 */
	private array $tips = [
		"&bServer &7Tip: Claim land early to control the war.",
		"&bServer &7Tip: Keep kits organized before your next push.",
		"&bServer &7Tip: Use /core modules to check the server core.",
	];

	protected function boot(ModuleContext $context) : void{
		$this->config = $context->getJsonResource("vision/modules/pulse.json");
		$this->tips = array_values(array_filter((array) ($this->config["tips"] ?? $this->tips), static fn(mixed $tip) : bool => is_string($tip) && $tip !== ""));
		$this->taskHandler = $context->getScheduler()->scheduleRepeatingTask(
			new ClosureTask(function() use ($context) : void{
				$this->broadcastPulse($context);
			}),
			(int) ($this->config["interval_ticks"] ?? 200)
		);

		$context->getLogger()->info((string) ($this->config["messages"]["ready"] ?? "Scheduled pulse task"));
	}

	public function onDisable() : void{
		if($this->taskHandler !== null){
			$this->taskHandler->cancel();
			$this->taskHandler = null;
		}
	}

	private function broadcastPulse(ModuleContext $context) : void{
		$status = $this->getStatusModule();
		$online = count($context->getServer()->getOnlinePlayers());
		$uptime = $status !== null ? $status->getUptimeSeconds() : 0;
		$tip = $this->tips[$this->tipIndex % count($this->tips)];
		$this->tipIndex++;

		$template = (string) ($this->config["message"] ?? "&8[&bServer&8] &7Online: &f{online}&7 | Uptime: &f{uptime}s &8| &f{tip}");
		$message = TextFormat::colorize(str_replace(["{online}", "{uptime}", "{tip}"], [(string) $online, (string) $uptime, $tip], $template));

		foreach($context->getServer()->getOnlinePlayers() as $player){
			$player->sendActionBarMessage($message);
		}
	}

	private function getStatusModule() : ?StatusModule{
		$module = $this->getContext()->getManager()->get("status");
		return $module instanceof StatusModule ? $module : null;
	}
}
