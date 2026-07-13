<?php

declare(strict_types=1);

namespace vision\module\branding;

use JsonException;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\utils\TextFormat;
use vision\module\AbstractModule;
use vision\module\ModuleContext;
use vision\module\status\StatusModule;

final class BrandingModule extends AbstractModule implements Listener{
	/**
	 * @var array<string, mixed>
	 */
	private array $config = [];

    /**
     * @throws JsonException
     */
    protected function boot(ModuleContext $context) : void{
		$this->config = $context->getJsonResource("vision/modules/branding.json");
		$context->getLogger()->info(TextFormat::colorize((string) ($this->config["messages"]["ready"] ?? "&aBranding module ready")));
	}

	public function onEnable() : void{
		$status = $this->getStatusModule();
		if($status !== null){
			$this->getContext()->getLogger()->info(
				TextFormat::colorize("&7Core online &8(&f" . $status->getStatusLine() . "&8)")
			);
		}
	}

	public function onDisable() : void{
		$this->getContext()->getLogger()->info(TextFormat::colorize((string) ($this->config["messages"]["offline"] ?? "&7Branding module offline")));
	}

	public function onPlayerJoin(PlayerJoinEvent $event) : void{
		$player = $event->getPlayer();
		$name = $player->getName();

		$event->setJoinMessage(TextFormat::colorize(str_replace("{player}", $name, (string) ($this->config["messages"]["join"] ?? "&8[&a+&8] &f{player} &7joined the server"))));
		$player->sendTitle(
			TextFormat::colorize((string) ($this->config["title"]["main"] ?? "&bWelcome")),
			TextFormat::colorize((string) ($this->config["title"]["sub"] ?? "&7OP factions ready for the grind")),
			(int) ($this->config["title"]["fade_in"] ?? 10),
			(int) ($this->config["title"]["stay"] ?? 40),
			(int) ($this->config["title"]["fade_out"] ?? 10)
		);
		$player->sendActionBarMessage(TextFormat::colorize((string) ($this->config["messages"]["action_bar"] ?? "&7Connected to the server core")));
	}

	public function onPlayerQuit(PlayerQuitEvent $event) : void{
		$name = $event->getPlayer()->getName();
		$event->setQuitMessage(TextFormat::colorize(str_replace("{player}", $name, (string) ($this->config["messages"]["quit"] ?? "&8[&c-&8] &f{player} &7left the server"))));
	}

	private function getStatusModule() : ?StatusModule{
		$module = $this->getContext()->getManager()->get("status");
		return $module instanceof StatusModule ? $module : null;
	}
}
