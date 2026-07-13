<?php

declare(strict_types=1);

namespace vision\module\enchant\factory;

use vision\module\enchant\types\EnchantType;

interface EnchantTypeFactory{
	/**
	 * @return list<EnchantType>
	 */
	public function create() : array;
}
