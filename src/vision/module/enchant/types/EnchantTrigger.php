<?php

declare(strict_types=1);

namespace vision\module\enchant\types;

enum EnchantTrigger : string{
	case ON_HIT = "on_hit";
	case ON_DAMAGED = "on_damaged";
	case ON_KILL = "on_kill";
	case ON_PROJECTILE_HIT = "on_projectile_hit";
	case ON_USE = "on_use";
	case ON_BLOCK_BREAK = "on_block_break";
	case ON_MOVE = "on_move";
	case ON_ARMOR_TICK = "on_armor_tick";
}
