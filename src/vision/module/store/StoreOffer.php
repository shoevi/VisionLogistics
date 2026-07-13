<?php

declare(strict_types=1);

namespace vision\module\store;

use pocketmine\item\Item;

final class StoreOffer{
	/**
	 * @param list<Item> $rewards
	 */
	public function __construct(
		public int $slot,
		public string $name,
		public int $price,
		public array $rewards
	){
	}
}
