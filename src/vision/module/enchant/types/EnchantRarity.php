<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

enum EnchantRarity : string{
	case SIMPLE = "simple";
	case UNIQUE = "unique";
	case ELITE = "elite";
	case ULTIMATE = "ultimate";
	case LEGENDARY = "legendary";
	case COSMIC = "cosmic";

	public function label() : string{
		return match($this){
			self::SIMPLE => "Simple",
			self::UNIQUE => "Unique",
			self::ELITE => "Elite",
			self::ULTIMATE => "Ultimate",
			self::LEGENDARY => "Legendary",
			self::COSMIC => "Cosmic",
		};
	}

	public function weight() : int{
		return match($this){
			self::SIMPLE => 1,
			self::UNIQUE => 2,
			self::ELITE => 3,
			self::ULTIMATE => 4,
			self::LEGENDARY => 5,
			self::COSMIC => 6,
		};
	}
}
