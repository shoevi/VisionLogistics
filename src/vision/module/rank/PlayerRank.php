<?php

declare(strict_types=1);

namespace vision\module\rank;

enum PlayerRank : string{
	case NEWBIE = "newbie";
	case MEMBER = "member";
	case SKILLED = "skilled";
	case ELITE = "elite";
	case MASTER = "master";
	case LEGEND = "legend";
	case CHAMPION = "champion";
	case MYTHIC = "mythic";

	public function label() : string{
		return match($this){
			self::NEWBIE => "Newbie",
			self::MEMBER => "Member",
			self::SKILLED => "Skilled",
			self::ELITE => "Elite",
			self::MASTER => "Master",
			self::LEGEND => "Legend",
			self::CHAMPION => "Champion",
			self::MYTHIC => "Mythic",
		};
	}

	public function badge() : string{
		return match($this){
			self::NEWBIE => "&7Newbie",
			self::MEMBER => "&fMember",
			self::SKILLED => "&aSkilled",
			self::ELITE => "&bElite",
			self::MASTER => "&9Master",
			self::LEGEND => "&dLegend",
			self::CHAMPION => "&5Champion",
			self::MYTHIC => "&6Mythic",
		};
	}

	public function power() : int{
		return match($this){
			self::NEWBIE => 1,
			self::MEMBER => 2,
			self::SKILLED => 3,
			self::ELITE => 4,
			self::MASTER => 5,
			self::LEGEND => 6,
			self::CHAMPION => 7,
			self::MYTHIC => 8,
		};
	}

	public static function fromInput(string $input) : self{
		return self::tryFrom(strtolower(trim($input))) ?? self::NEWBIE;
	}

	public static function fromPoints(int $points) : self{
		return match(true){
			$points >= 4000 => self::MYTHIC,
			$points >= 2800 => self::CHAMPION,
			$points >= 1900 => self::LEGEND,
			$points >= 1250 => self::MASTER,
			$points >= 800 => self::ELITE,
			$points >= 420 => self::SKILLED,
			$points >= 150 => self::MEMBER,
			default => self::NEWBIE,
		};
	}
}
