<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

final class AppliedEnchant{
	public function __construct(
		public string $id,
		public int $level
	){
	}
}
