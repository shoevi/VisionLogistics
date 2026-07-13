<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

use pocketmine\event\Event;
use pocketmine\item\Item;
use pocketmine\player\Player;
use function array_key_exists;

final class ProcContext{
	/**
	 * @param array<string, mixed> $context
	 * @param list<Item> $extraItems
	 */
	public function __construct(
		public Player $actor,
		public EnchantTrigger $trigger,
		public Item $sourceItem,
		public array $context = [],
		public array $extraItems = []
	){
	}

	public function getEvent() : ?Event{
		$event = $this->context["event"] ?? null;
		return $event instanceof Event ? $event : null;
	}

	public function has(string $key) : bool{
		return array_key_exists($key, $this->context);
	}

	public function get(string $key, mixed $default = null) : mixed{
		return $this->has($key) ? $this->context[$key] : $default;
	}
}
