<?php

declare(strict_types=1);

namespace vision\module\enchant\factory;

use vision\module\enchant\types\BloodrushEnchant;
use vision\module\enchant\types\BarricadeDriveEnchant;
use vision\module\enchant\types\ChainbreakerEnchant;
use vision\module\enchant\types\ConfigurablePvpEnchant;
use vision\module\enchant\types\CrownbreakerEnchant;
use vision\module\enchant\types\CringeEnchant;
use vision\module\enchant\types\DeadzoneEnchant;
use vision\module\enchant\types\DuelistTempoEnchant;
use vision\module\enchant\types\EnchantRarity;
use vision\module\enchant\types\EnchantTrigger;
use vision\module\enchant\types\EnchantType;
use vision\module\enchant\types\ExecutionerEnchant;
use vision\module\enchant\types\GoremaulEnchant;
use vision\module\enchant\types\GravityWellEnchant;
use vision\module\enchant\types\IronMaelstromEnchant;
use vision\module\enchant\types\BacklashCoreEnchant;
use vision\module\enchant\types\BastionSentinelEnchant;
use vision\module\enchant\types\GuardianPhalanxEnchant;
use vision\module\enchant\types\LastStandMatrixEnchant;
use vision\module\enchant\types\LeviathanWardEnchant;
use vision\module\enchant\types\LifelineEnchant;
use vision\module\enchant\types\MonolithWardEnchant;
use vision\module\enchant\types\OracleMeshEnchant;
use vision\module\enchant\types\OutnumberedCoreEnchant;
use vision\module\enchant\types\ParadoxVeilEnchant;
use vision\module\enchant\types\PhasewalkerEnchant;
use vision\module\enchant\types\PurgeEnchant;
use vision\module\enchant\types\ReaverShroudEnchant;
use vision\module\enchant\types\ReverbStrikeEnchant;
use vision\module\enchant\types\RiftBarrageEnchant;
use vision\module\enchant\types\RampartTotemEnchant;
use vision\module\enchant\types\ShadowhookEnchant;
use vision\module\enchant\types\ShrapnelVolleyEnchant;
use vision\module\enchant\types\SiegecleaverEnchant;
use vision\module\enchant\types\SunderPulseEnchant;
use vision\module\enchant\types\SunflareEnchant;
use vision\module\enchant\types\VectorLockEnchant;
use vision\module\enchant\types\VoidfangEnchant;
use vision\module\enchant\types\WatchtowerOverwatchEnchant;

final class BuiltInEnchantTypeFactory implements EnchantTypeFactory{
	/**
	 * @return list<EnchantType>
	 */
	public function create() : array{
		return [
			new CringeEnchant(),
			new ExecutionerEnchant(),
			new LifelineEnchant(),
			new PurgeEnchant(),
			new ChainbreakerEnchant(),
			new PhasewalkerEnchant(),
			new BloodrushEnchant(),
			new VectorLockEnchant(),
			new ParadoxVeilEnchant(),
			new RiftBarrageEnchant(),
			new OutnumberedCoreEnchant(),
			new GravityWellEnchant(),
			new BacklashCoreEnchant(),
			new GuardianPhalanxEnchant(),
			new BastionSentinelEnchant(),
			new RampartTotemEnchant(),
			new WatchtowerOverwatchEnchant(),
			new LeviathanWardEnchant(),
			new DeadzoneEnchant(),
			new ReverbStrikeEnchant(),
			new IronMaelstromEnchant(),
			new SunderPulseEnchant(),
			new LastStandMatrixEnchant(),
			new ShrapnelVolleyEnchant(),
			new DuelistTempoEnchant(),
			...$this->createPvpExpansionEnchants(),
		];
	}

	/**
	 * @return list<EnchantType>
	 */
	private function createPvpExpansionEnchants() : array{
		return [
			new VoidfangEnchant(),
			new ConfigurablePvpEnchant("soulrend", "&c✦ Soulrend", EnchantRarity::ULTIMATE, 5, [EnchantTrigger::ON_HIT], 0.14, 0.03, 1.0, "Violent cleave that tears through stacked melee trades around your target.", ["weapon", "sword"], 49, "cleave_burst", ["base_bonus_damage" => 1.2, "radius" => 3.6, "splash_damage" => 1.4, "max_targets" => 2, "push_strength" => 0.18]),
			new ConfigurablePvpEnchant("stormedge", "&b✦ Stormedge", EnchantRarity::LEGENDARY, 4, [EnchantTrigger::ON_HIT], 0.12, 0.03, 1.4, "Charged edge that forks arc damage through clustered enemies.", ["weapon", "sword"], 47, "chain_arc", ["base_bonus_damage" => 1.0, "chain_damage" => 1.35, "radius" => 4.4, "max_targets" => 3]),
			new ConfigurablePvpEnchant("duelmark", "&e✦ Duelmark", EnchantRarity::LEGENDARY, 5, [EnchantTrigger::ON_HIT], 0.13, 0.03, 0.95, "Punishes isolated opponents with clean 1v1 burst and sustain.", ["weapon", "sword"], 53, "duelist_edge", ["duel_radius" => 4.2, "duel_count_cap" => 4, "isolated_bonus" => 2.4, "contested_bonus" => 1.0, "heal" => 0.7]),
			new ShadowhookEnchant(),
			new CrownbreakerEnchant(),
			new SunflareEnchant(),
			new ConfigurablePvpEnchant("graveleech", "&4✦ Graveleech", EnchantRarity::LEGENDARY, 5, [EnchantTrigger::ON_HIT], 0.14, 0.03, 1.2, "Feeds off crowd pressure, rewarding sword users who commit into stacks.", ["weapon", "sword"], 48, "surrounded_frenzy", ["radius" => 4.6, "base_bonus_damage" => 1.0, "bonus_per_target" => 0.32, "max_bonus_damage" => 5.4, "heal" => 0.8]),
			new SiegecleaverEnchant(),
			new ConfigurablePvpEnchant("skullcrusher", "&8✦ Skullcrusher", EnchantRarity::LEGENDARY, 4, [EnchantTrigger::ON_HIT], 0.12, 0.03, 1.6, "Brutal vertical slam that spikes axe burst and disorients grouped targets.", ["weapon", "axe"], 50, "crater_slam", ["base_bonus_damage" => 1.8, "lift" => 0.34, "radius" => 4.1, "shock_damage" => 1.2, "push_strength" => 0.28, "max_targets" => 3]),
			new ConfigurablePvpEnchant("raider_bane", "&c✦ Raider Bane", EnchantRarity::LEGENDARY, 5, [EnchantTrigger::ON_HIT], 0.14, 0.03, 1.0, "Anti-rush axe routine that ramps harder the more bodies are near the fight.", ["weapon", "axe"], 52, "surrounded_frenzy", ["radius" => 4.8, "base_bonus_damage" => 1.1, "bonus_per_target" => 0.36, "max_bonus_damage" => 5.8, "heal" => 0.7]),
			new GoremaulEnchant(),
			new ConfigurablePvpEnchant("wrecking_arc", "&9✦ Wrecking Arc", EnchantRarity::ULTIMATE, 4, [EnchantTrigger::ON_HIT], 0.11, 0.03, 1.5, "Arc shear that lets axes threaten a clustered line instead of only one victim.", ["weapon", "axe"], 47, "chain_arc", ["base_bonus_damage" => 1.2, "chain_damage" => 1.45, "radius" => 4.0, "max_targets" => 2]),
			new ConfigurablePvpEnchant("bonequake", "&f✦ Bonequake", EnchantRarity::LEGENDARY, 4, [EnchantTrigger::ON_HIT], 0.12, 0.03, 1.7, "Quaking impact that cracks the floor under the victim and throws off support players.", ["weapon", "axe"], 46, "crater_slam", ["base_bonus_damage" => 1.7, "lift" => 0.26, "radius" => 4.4, "shock_damage" => 1.1, "push_strength" => 0.30, "max_targets" => 4]),
			new ConfigurablePvpEnchant("butcher_stampede", "&6✦ Butcher Stampede", EnchantRarity::ULTIMATE, 5, [EnchantTrigger::ON_HIT], 0.13, 0.03, 1.1, "Rampage cleaver that stacks free pressure into box fights and chase downs.", ["weapon", "axe"], 49, "cleave_burst", ["base_bonus_damage" => 1.4, "radius" => 3.9, "splash_damage" => 1.5, "max_targets" => 3, "push_strength" => 0.16]),
			new ConfigurablePvpEnchant("oblivion_hatchet", "&5✦ Oblivion Hatchet", EnchantRarity::COSMIC, 4, [EnchantTrigger::ON_HIT], 0.12, 0.03, 1.35, "Void-tuned axe finisher that punishes targets trying to disengage on low HP.", ["weapon", "axe"], 53, "precision_execute", ["base_bonus_damage" => 1.7, "execute_scale" => 2.3, "bonus_per_level" => 0.36, "max_bonus_damage" => 6.0]),
			new ConfigurablePvpEnchant("citadel_skin", "&7✦ Citadel Skin", EnchantRarity::ULTIMATE, 4, [EnchantTrigger::ON_DAMAGED], 0.12, 0.03, 2.5, "Fortress plating that shaves burst and kicks melee pressure back off your body.", ["armor", "chestplate"], 33, "retaliation_shell", ["damage_reduction" => 0.15, "reflect_scale" => 0.25, "flat_reflect" => 0.8, "max_reflect_damage" => 4.8, "repel_strength" => 0.22]),
			new ConfigurablePvpEnchant("retaliator_grid", "&b✦ Retaliator Grid", EnchantRarity::LEGENDARY, 5, [EnchantTrigger::ON_DAMAGED], 0.13, 0.03, 2.3, "Reactive armor lattice that turns incoming combos into reflected arc pressure.", ["armor", "helmet", "chestplate"], 34, "retaliation_shell", ["damage_reduction" => 0.13, "reflect_scale" => 0.30, "flat_reflect" => 0.9, "max_reflect_damage" => 5.0, "repel_strength" => 0.26]),
			new BarricadeDriveEnchant(),
			new ConfigurablePvpEnchant("ember_aegis", "&6✦ Ember Aegis", EnchantRarity::LEGENDARY, 4, [EnchantTrigger::ON_DAMAGED], 0.12, 0.03, 3.6, "Heated armor discharge that buys breathing room and chips the collapse pack.", ["armor", "chestplate"], 23, "panic_bulwark", ["damage_reduction" => 0.15, "push_strength" => 0.34, "radius" => 4.2, "max_targets" => 3, "burst_damage" => 1.5, "heal" => 0.5]),
			new OracleMeshEnchant(),
			new MonolithWardEnchant(),
			new ConfigurablePvpEnchant("frost_battery", "&b✦ Frost Battery", EnchantRarity::ULTIMATE, 4, [EnchantTrigger::ON_ARMOR_TICK], 1.0, 0.0, 3.1, "Cryo cell that repeatedly suppresses enemy movement around your feet.", ["armor", "boots", "helmet"], 18, "suppressor_tick", ["radius" => 4.6, "damage" => 0.9, "max_targets" => 3]),
			new ReaverShroudEnchant(),
		];
	}
}
