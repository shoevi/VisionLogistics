<?php

declare(strict_types=1);

namespace vision\module\faction;

enum FactionRank : string{
	case OWNER = "owner";
	case CO_LEADER = "co_leader";
	case CAPTAIN = "captain";
	case OFFICER = "officer";
	case MEMBER = "member";
	case RECRUIT = "recruit";

	public function label() : string{
		return match($this){
			self::OWNER => "Owner",
			self::CO_LEADER => "Co-Leader",
			self::CAPTAIN => "Captain",
			self::OFFICER => "Officer",
			self::MEMBER => "Member",
			self::RECRUIT => "Recruit",
		};
	}

	public function badge() : string{
		return match($this){
			self::OWNER => "&6Owner",
			self::CO_LEADER => "&dCo-Leader",
			self::CAPTAIN => "&bCaptain",
			self::OFFICER => "&bOfficer",
			self::MEMBER => "&fMember",
			self::RECRUIT => "&7Recruit",
		};
	}

	public function power() : int{
		return match($this){
			self::OWNER => 6,
			self::CO_LEADER => 5,
			self::CAPTAIN => 4,
			self::OFFICER => 3,
			self::MEMBER => 2,
			self::RECRUIT => 1,
		};
	}

	public function canManageMembers() : bool{
		return $this->power() >= self::OFFICER->power();
	}

	public function canManageClaims() : bool{
		return $this->power() >= self::OFFICER->power();
	}

	public function canInviteMembers() : bool{
		return $this->power() >= self::MEMBER->power();
	}

	public function canKickMembers() : bool{
		return $this->power() >= self::OFFICER->power();
	}

	public function canSetHome() : bool{
		return $this->power() >= self::OFFICER->power();
	}

	public function canManageMotd() : bool{
		return $this->power() >= self::CAPTAIN->power();
	}

	public function canDisband() : bool{
		return $this === self::OWNER || $this === self::CO_LEADER;
	}

	public function canTransferOwnership() : bool{
		return $this === self::OWNER;
	}

	public function promoted() : ?self{
		return match($this){
			self::RECRUIT => self::MEMBER,
			self::MEMBER => self::OFFICER,
			self::OFFICER => self::CAPTAIN,
			self::CAPTAIN => self::CO_LEADER,
			self::CO_LEADER, self::OWNER => null,
		};
	}

	public function demoted() : ?self{
		return match($this){
			self::OWNER => self::CO_LEADER,
			self::CO_LEADER => self::CAPTAIN,
			self::CAPTAIN => self::OFFICER,
			self::OFFICER => self::MEMBER,
			self::MEMBER => self::RECRUIT,
			self::RECRUIT => null,
		};
	}

	public static function tryFromInput(string $input) : ?self{
		return self::tryFrom(strtolower(trim($input)));
	}
}
