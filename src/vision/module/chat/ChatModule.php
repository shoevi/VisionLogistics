<?php

declare(strict_types=1);

namespace vision\module\chat;

use JsonException;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerChatEvent;
use pocketmine\player\chat\ChatFormatter;
use pocketmine\utils\TextFormat;
use vision\module\AbstractModule;
use vision\module\ModuleContext;

final class ChatModule extends AbstractModule implements Listener{
	/**
	 * @var array<string, mixed>
	 */
	private array $config = [];

    /**
     * @throws JsonException
     */
    protected function boot(ModuleContext $context) : void{
		$this->config = $context->getJsonResource("vision/modules/chat.json");
		$context->getLogger()->info((string) ($this->config["messages"]["ready"] ?? "Chat module ready"));
	}

	public function onPlayerChat(PlayerChatEvent $event) : void{
		$displayName = $event->getPlayer()->getDisplayName();
		$format = (string) ($this->config["format"] ?? "{display} &8» &7{message}");

		$formatter = new class($displayName, $format) implements ChatFormatter{
			public function __construct(
				private string $displayName,
				private string $format
			){
			}

			public function format(string $username, string $message) : string{
				return TextFormat::colorize(str_replace(["{display}", "{message}", "{player}"], [$this->displayName, $message, $username], $this->format));
			}
		};

		$event->setFormatter($formatter);
	}
}
