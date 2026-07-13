<?php

declare(strict_types=1);

namespace vision\module\enchant;

use InvalidArgumentException;
use vision\module\enchant\types\EnchantType;
use function array_keys;
use function usort;

final class EnchantRegistry{
	/**
	 * @var array<string, EnchantType>
	 */
	private array $definitions = [];

	public function register(EnchantType $definition) : void{
		if(isset($this->definitions[$definition->id()])){
			throw new InvalidArgumentException("Enchant '{$definition->id()}' is already registered");
		}

		$this->definitions[$definition->id()] = $definition;
	}

	/**
	 * @param list<EnchantType> $definitions
	 */
	public function registerMany(array $definitions) : void{
		foreach($definitions as $definition){
			$this->register($definition);
		}
	}

	public function get(string $id) : ?EnchantType{
		return $this->definitions[$id] ?? null;
	}

	/**
	 * @return list<EnchantType>
	 */
	public function all() : array{
		$all = array_values($this->definitions);
		usort($all, static fn(EnchantType $a, EnchantType $b) : int => $a->id() <=> $b->id());
		return $all;
	}

	/**
	 * @return list<string>
	 */
	public function ids() : array{
		$ids = array_keys($this->definitions);
		sort($ids);
		return $ids;
	}
}
