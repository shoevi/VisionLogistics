<?php

declare(strict_types=1);

namespace vision\module\rank;

enum StaffRank : string{
	case NONE = "none";
	case HELPER = "helper";
	case MODERATOR = "moderator";
	case ADMIN = "admin";
	case OWNER = "owner";

	public function label() : string{
		return match($this){
			self::NONE => "Player",
			self::HELPER => "Helper",
			self::MODERATOR => "Moderator",
			self::ADMIN => "Admin",
			self::OWNER => "Owner",
		};
	}

	public function badge() : string{
		return match($this){
			self::NONE => "",
			self::HELPER => "&aHelper",
			self::MODERATOR => "&bMod",
			self::ADMIN => "&cAdmin",
			self::OWNER => "&6Owner",
		};
	}

	public function isStaff() : bool{
		return $this !== self::NONE;
	}

	public function power() : int{
		return match($this){
			self::NONE => 0,
			self::HELPER => 1,
			self::MODERATOR => 2,
			self::ADMIN => 3,
			self::OWNER => 4,
		};
	}

	public static function fromInput(string $input) : self{
		return self::tryFrom(strtolower(trim($input))) ?? self::NONE;
	}
}
