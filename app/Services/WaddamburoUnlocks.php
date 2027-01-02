<?php

namespace App\Services;

use App\Enums\TaikoGameVersion;
use App\GameProtocol\Support\ItemShopCatalog;
use App\Models\Player;
use App\Models\PlayerCosmetic;
use App\Models\PlayerShopItem;
use App\Models\Song;
use Illuminate\Support\Facades\File;

/**
 * Waddamburo's "Only what I earned" mode: what a player has not earned yet. Only items with a known way to earn
 * them in Green lock (research/wiki in the lab repo): the goods Green's reward shop sold, every season, and the AI battle
 * win rewards (Green's and Nijiiro's), and what Green's condition titles give (green_reward_table.json: title → song, tone, costume parts);
 * the costume parts Nijiiro gives for playing a song (WaddamburoTitles::songItems);
 * and the goods with no way to earn them in Green that Waddamburo's shop sells by the day (WaddamburoShopPool: Katsu
 * Medal goods, older versions', expired campaigns'), and the collab puchi of Waddamburo's events (WaddamburoEvents); everything else stays
 * free (the other puchi, tones 6+; every make but the plain face is a Katsu good). Owned: bought in Waddamburo's
 * shop, AI battle wins (verified), the item's title earned (here or on a cabinet), or unlocked on a real Green cabinet
 * (the card's Green row). Off (the default): nothing locks.
 */
class WaddamburoUnlocks
{
    /** Item type (Green's shop numbering) → the cosmetics row's costume slot. */
    public const COSTUME_SLOTS = [3 => 1, 5 => 2, 4 => 3, 6 => 4, 7 => 5];

    /**
     * Green's AI battle rewards: [type, id (songs by uniqueId), total wins] (wiki 作品/新AC/AIバトル演奏/グリーン).
     */
    public const AI_BATTLE_REWARDS = [
        [1, 819, 3], // カラフルボイス
        [1, 834, 25], // 疾風怒濤
        [1, 833, 55], // Goldfish City
        [5, 119, 85], // head マンガ目
        [1, 835, 125], // What's in the box?
        [4, 118, 175], // body アフロディーテー
        [1, 826, 225], // アムピト♢リーテー
        [5, 104, 275], // head ふきだし
    ];

    /**
     * Nijiiro's AI battle rewards: [type (0 a title), id, total wins] (its reward table, release type 42), on the same
     * wins as Green's. Its three songs (2, 125 and 250 wins) are not locked: Nijiiro's songs never are.
     */
    public const NIJIIRO_AI_BATTLE_REWARDS = [
        [0, 781, 1], [0, 782, 10], [7, 127, 25], [0, 783, 50], [3, 153, 75], [0, 784, 100], [0, 785, 150], [7, 125, 175],
        [0, 786, 200], [0, 787, 300], [3, 151, 350], [0, 788, 400], [0, 789, 500], [0, 790, 600], [3, 152, 765],
        [7, 126, 876], [0, 791, 1000], [0, 792, 2000], [0, 793, 3000], [0, 794, 4000], [0, 795, 5000], [0, 796, 10000],
    ];

    /** The reward table's columns → item type. */
    private const REWARD_COLUMNS = ['song' => 1, 'tone' => 2, 'kigurumi' => 3, 'body' => 4, 'head' => 5];

    /** Item type → the name the client and the website use. */
    public const TYPES = [1 => 'songs', 2 => 'tones', 3 => 'kigurumi', 4 => 'body', 5 => 'head', 6 => 'face', 7 => 'puchi'];

    public function earnedOnly(Player $player): bool
    {
        // A player with no Waddamburo row yet starts earned-only too (the column's default).
        return (bool) ($player->cosmetics()->where('game_version', PlayerCosmetic::WADDAMBURO)->value('wdb_earned_only') ?? true);
    }

    /**
     * What stays hidden for the player, by kind: stock songs as musicids, everything else as item ids. Empty lists
     * when the mode is off.
     *
     * @return array<string, list<int|string>>
     */
    public function locked(Player $player): array
    {
        $locked = array_fill_keys(array_values(self::TYPES), []);
        if (! $this->earnedOnly($player)) {
            return $locked;
        }
        $owned = $this->owned($player);
        foreach ($this->sold() as [$type, $id]) {
            if (isset(self::TYPES[$type]) && ! in_array($id, $owned[$type] ?? [], true)) {
                $locked[self::TYPES[$type]][] = $id;
            }
        }
        // Songs are sold by uniqueId; the client knows them by musicid.
        $locked['songs'] = Song::query()->where('version', TaikoGameVersion::Green->value)
            ->whereIn('unique_id', $locked['songs'])->orderBy('music_id')->pluck('music_id')->all();

        return $locked;
    }

    /**
     * A costume as it can be worn now. The saved set keeps its original items.
     *
     * @param  array<string, int>  $costume
     * @param  array<string, list<int|string>>  $locked
     * @return array<string, int>
     */
    public static function visibleCostume(array $costume, array $locked, bool $danCostumeLocked): array
    {
        foreach (self::COSTUME_SLOTS as $type => $slot) {
            $key = "costume_{$slot}";
            if (in_array($costume[$key], $locked[self::TYPES[$type]] ?? [], true)) {
                $costume[$key] = 0;
            }
        }

        if ($danCostumeLocked && $costume['costume_1'] === PlayerCosmetic::DAN_COSTUME) {
            $costume['costume_1'] = 0;
        }

        return $costume;
    }

    /** Whether the player may wear or play this item (type as Green's shop numbers it). */
    public function allows(Player $player, int $type, int|string $id): bool
    {
        return ! in_array($id, $this->locked($player)[self::TYPES[$type]] ?? [], true);
    }

    /** Kinds reward_shop's reward animation shows (PushReward): songs, kigurumi, bodies, heads. */
    private const SHOWN_TYPES = [1, 3, 4, 5];

    /**
     * Rewards earned in Waddamburo (AI battle wins, condition titles) the game has not shown yet, whatever the unlock
     * mode: [type, id, music_id] (songs by uniqueId, with their musicid). Bought goods (seen in the shop) and what the
     * card already had on a Green cabinet are not new.
     *
     * For Nijiiro's results: the titles themselves (type 0) and costume parts, each title before what it gives, the last
     * earned first. AI battle wins have their own screens there, and its songs never lock.
     *
     * @return list<array{type: int, id: int, music_id: ?string}>
     */
    public function pending(Player $player, bool $nijiiro = false): array
    {
        $song = $nijiiro ? app(WaddamburoTitles::class)->ofLastSong($player) : null;
        $wdb = $player->cosmetics()->where('game_version', PlayerCosmetic::WADDAMBURO)->first();
        $earned = [];
        $wins = $nijiiro ? 0 : app(WaddamburoAiBattles::class)->progress((int) $player->baid)['wins'];
        foreach (self::AI_BATTLE_REWARDS as [$type, $id, $needed]) {
            if ($wins >= $needed) {
                $earned["{$type}:{$id}"] = [$type, $id];
            }
        }
        $gives = [];
        foreach ($this->titleRewards() as [$type, $id, $title]) {
            $gives[$title][] = [$type, $id];
        }
        foreach (array_reverse(array_map('intval', $wdb?->unlocked_titles ?? [])) as $title) {
            if ($song !== null && ! in_array($title, $song['titles'], true)) {
                continue;
            }
            foreach ([...($nijiiro ? [[0, $title]] : []), ...($gives[$title] ?? [])] as [$type, $id]) {
                $earned["{$type}:{$id}"] = [$type, $id];
            }
        }
        foreach ($nijiiro ? self::COSTUME_SLOTS : [] as $type => $slot) {
            foreach (array_reverse(($wdb?->unlocked_costumes ?? [])[(string) $slot] ?? []) as $id) {
                if (! in_array("{$type}:{$id}", $song['items'], true)) {
                    continue;
                }
                $earned["{$type}:{$id}"] = [$type, (int) $id];
            }
        }
        $green = $player->cosmetics()->where('game_version', TaikoGameVersion::Green->value)->first();
        $old = [...array_map(fn ($id) => '1:'.(int) $id, $player->unlocked_song_numbers ?? []),
            ...PlayerShopItem::query()->where('baid', $player->baid)->where('game_version', PlayerCosmetic::WADDAMBURO)
                ->get(['item_type', 'item_id'])->map(fn (PlayerShopItem $item): string => $item->item_type.':'.$item->item_id)->all()];
        foreach (self::COSTUME_SLOTS as $type => $slot) {
            foreach (($green?->unlocked_costumes ?? [])[(string) $slot] ?? [] as $id) {
                $old[] = $type.':'.(int) $id;
            }
        }
        $skip = array_flip([...$old, ...($wdb?->wdb_seen_rewards ?? [])]);
        $new = array_values(array_filter($earned, fn (array $item, string $key): bool => ! isset($skip[$key])
            && in_array($item[0], $nijiiro ? [0, ...array_keys(self::COSTUME_SLOTS)] : self::SHOWN_TYPES, true), ARRAY_FILTER_USE_BOTH));
        $musicIds = Song::query()->where('version', TaikoGameVersion::Green->value)
            ->whereIn('unique_id', array_column(array_filter($new, fn (array $item) => $item[0] === 1), 1))->pluck('music_id', 'unique_id');

        return array_map(fn (array $item): array => ['type' => $item[0], 'id' => $item[1],
            'music_id' => $item[0] === 1 ? $musicIds->get($item[1]) : null], $new);
    }

    /** The game showed these rewards ([type, id] pairs): they are no longer pending. */
    public function markSeen(Player $player, array $items): void
    {
        $wdb = PlayerCosmetic::query()->firstOrCreate(['baid' => $player->baid, 'game_version' => PlayerCosmetic::WADDAMBURO]);
        $wdb->wdb_seen_rewards = array_values(array_unique([...$wdb->wdb_seen_rewards ?? [],
            ...array_map(fn (array $item): string => (int) $item[0].':'.(int) $item[1], $items)]));
        $wdb->save();
    }

    /**
     * Every item that locks: Green's shop goods (any season), the AI battle and title rewards, Waddamburo's shop pool.
     *
     * @return list<array{int, int}>
     */
    private function sold(): array
    {
        $items = [];
        foreach (self::AI_BATTLE_REWARDS as [$type, $id]) {
            $items["{$type}:{$id}"] = [$type, $id];
        }
        foreach (self::NIJIIRO_AI_BATTLE_REWARDS as [$type, $id]) {
            if ($type !== 0) {
                $items["{$type}:{$id}"] = [$type, $id];
            }
        }
        foreach ($this->titleRewards() as [$type, $id]) {
            $items["{$type}:{$id}"] = [$type, $id];
        }
        foreach ([...app(WaddamburoTitles::class)->songItems(), ...app(WaddamburoShopPool::class)->items()] as [$type, $id]) {
            $items["{$type}:{$id}"] = [$type, $id];
        }
        foreach (app(WaddamburoKatsuShop::class)->items() as [$type, $id]) {
            $items["{$type}:{$id}"] = [$type, $id];
        }
        foreach (app(WaddamburoEvents::class)->items() as [$type, $id]) {
            $items["{$type}:{$id}"] = [$type, $id];
        }
        foreach ((new ItemShopCatalog(TaikoGameVersion::Green, 0))->seasons as $season) {
            foreach ($season['items'] as $item) {
                $items[$item['item_type'].':'.$item['item_id']] = [(int) $item['item_type'], (int) $item['item_id']];
            }
        }

        return array_values($items);
    }

    /**
     * Green's reward table: [type, id, title] for every item a condition title gives (none when the data file is missing).
     *
     * @return list<array{int, int, int}>
     */
    private function titleRewards(): array
    {
        static $rewards = null;
        if ($rewards !== null) {
            return $rewards;
        }
        $path = config('taiko_green.data_path').DIRECTORY_SEPARATOR.'green'.DIRECTORY_SEPARATOR.'green_reward_table.json';
        $rewards = [];
        foreach (File::exists($path) ? (json_decode(File::get($path), true)['rewards'] ?? []) : [] as $row) {
            foreach (self::REWARD_COLUMNS as $column => $type) {
                if ((int) ($row[$column] ?? 0) > 0) {
                    $rewards[] = [$type, (int) $row[$column], (int) $row['title_id']];
                }
            }
        }

        return $rewards;
    }

    /**
     * Owned item ids by type: Waddamburo purchases plus the card's real Green cabinet unlocks.
     *
     * @return array<int, list<int>>
     */
    private function owned(Player $player): array
    {
        $owned = [];
        foreach (PlayerShopItem::query()->where('baid', $player->baid)->where('game_version', PlayerCosmetic::WADDAMBURO)
            ->get(['item_type', 'item_id']) as $item) {
            $owned[(int) $item->item_type][] = (int) $item->item_id;
        }
        $wins = app(WaddamburoAiBattles::class)->progress((int) $player->baid)['wins'];
        foreach (self::AI_BATTLE_REWARDS as [$type, $id, $needed]) {
            if ($wins >= $needed) {
                $owned[$type][] = $id;
            }
        }
        foreach (self::NIJIIRO_AI_BATTLE_REWARDS as [$type, $id, $needed]) {
            if ($wins >= $needed) {
                $owned[$type][] = $id;
            }
        }
        $owned[1] = [...($owned[1] ?? []), ...array_map('intval', $player->unlocked_song_numbers ?? [])];
        $green = $player->cosmetics()->where('game_version', TaikoGameVersion::Green->value)->first();
        $wdb = $player->cosmetics()->where('game_version', PlayerCosmetic::WADDAMBURO)->first();
        $titles = array_map('intval', [...($green?->unlocked_titles ?? []), ...($wdb?->unlocked_titles ?? [])]);
        foreach ($this->titleRewards() as [$type, $id, $title]) {
            if (in_array($title, $titles, true)) {
                $owned[$type][] = $id;
            }
        }
        // Event puchi owned by playing their song while their campaign ran (bought ones are shop items above).
        $owned[WaddamburoEvents::PUCHI] = [...($owned[WaddamburoEvents::PUCHI] ?? []), ...app(WaddamburoEvents::class)->owned((int) $player->baid)];
        $owned[2] = [...($owned[2] ?? []), ...array_map('intval', $green?->unlocked_tones ?? [])];
        foreach (self::COSTUME_SLOTS as $type => $slot) {
            $owned[$type] = [...($owned[$type] ?? []), ...array_map('intval', [...(($green?->unlocked_costumes ?? [])[(string) $slot] ?? []),
                ...(($wdb?->unlocked_costumes ?? [])[(string) $slot] ?? [])])];
        }

        return $owned;
    }
}
