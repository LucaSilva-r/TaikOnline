<?php

namespace App\Http\Controllers\Settings;

use App\Enums\TaikoGameVersion;
use App\GameProtocol\Support\TaikoTitleCatalog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\CostumeRequest;
use App\Models\GameCard;
use App\Models\Player;
use App\Models\PlayerCosmetic;
use App\Services\WaddamburoDanRank;
use App\Services\WaddamburoTitleGacha;
use App\Services\WaddamburoTitles;
use App\Services\WaddamburoUnlocks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CostumeController extends Controller
{
    public function edit(Request $request, TaikoTitleCatalog $titleCatalog): Response
    {
        $version = $request->attributes->get('taikoGameVersion');
        $card = GameCard::query()
            ->whereHas('player', fn ($query) => $query->where('user_id', $request->user()->id))
            ->with('player')
            ->first();

        $supported = $version instanceof TaikoGameVersion && $version->supportsCostumeSlots();
        $supportsTitlePlates = $version instanceof TaikoGameVersion && $version->supportsTitlePlates();

        $presets = array_fill(0, PlayerCosmetic::PRESET_COUNT, array_fill_keys(PlayerCosmetic::PRESET_KEYS, 0));
        $activePreset = 0;
        $title = '';
        $titlePlateId = 0;
        $officialTitles = $version instanceof TaikoGameVersion ? $titleCatalog->titles($request->attributes->get('cosmeticVersion') ?? $version) : [];
        $officialTitleId = 0;

        if ($card !== null && $supported && $version instanceof TaikoGameVersion) {
            $cosmetic = PlayerCosmetic::resolve($card->player->baid, $request->attributes->get('cosmeticVersion'));
            $presets = $cosmetic->normalizedPresets();
            $activePreset = min((int) $cosmetic->active_costume_preset, PlayerCosmetic::PRESET_COUNT - 1);
            $title = $cosmetic->title ?? '';
            $titlePlateId = (int) $cosmetic->titleplate_id;
            $officialTitleId = $titleCatalog->selectedTitleId($request->attributes->get('cosmeticVersion') ?? $version, $title, $titlePlateId);
        }

        $isWaddamburo = $request->attributes->get('taikoVersionIsWaddamburo') === true;
        $danCostumeLocked = $isWaddamburo && ! $this->hasDanRank($card?->player);
        $lockedCostumes = $isWaddamburo && $card !== null
            ? app(WaddamburoUnlocks::class)->locked($card->player) : [];
        unset($lockedCostumes['songs'], $lockedCostumes['tones']);
        $visiblePresets = array_map(
            fn (array $preset): array => WaddamburoUnlocks::visibleCostume($preset, $lockedCostumes, $danCostumeLocked),
            $presets
        );

        return Inertia::render('settings/DonChan', [
            'supported' => $supported,
            'supportsTitlePlates' => $supportsTitlePlates,
            'hasAccessCode' => $card !== null,
            'versionLabel' => $request->attributes->get('taikoVersionIsWaddamburo') ? 'Waddamburo' : ($version?->label() ?? ''),
            // Names only: the site shows no game art. Waddamburo's costumes are changed in the game itself.
            'costumes' => $request->attributes->get('taikoVersionIsWaddamburo') === true ? null : self::choices($version),
            'presets' => $visiblePresets,
            'activePreset' => $activePreset,
            'mydonName' => $card?->player->mydon_name ?? '',
            // Waddamburo shows the account's public name, not the Don-chan's.
            'showDonChanName' => ! $request->attributes->get('taikoVersionIsWaddamburo'),
            'title' => $title,
            'titlePlateId' => $titlePlateId,
            // Waddamburo's "Only what I earned": the titles earned (here or on a Green cabinet) only.
            // Waddamburo's title parts (Donder Hiroba's editor): the player's parts, the connectors, the gachas' names.
            'titleParts' => $card !== null && $request->attributes->get('taikoVersionIsWaddamburo') === true ? [
                'owned' => app(WaddamburoTitleGacha::class)->ownedParts($card->player),
                'connectors' => app(WaddamburoTitleGacha::class)->data()['b'],
                'banners' => array_map(fn (array $banner): array => ['key' => $banner['key'], 'name' => $banner['name']],
                    app(WaddamburoTitleGacha::class)->data()['banners']),
            ] : null,
            'officialTitles' => $card !== null && $request->attributes->get('taikoVersionIsWaddamburo') === true
                && app(WaddamburoUnlocks::class)->earnedOnly($card->player)
                ? array_values(array_filter($officialTitles, fn (array $title): bool => in_array($title['id'], app(WaddamburoTitles::class)->owned($card->player), true)))
                : $officialTitles,
            'officialTitleId' => $officialTitleId,
            'colorFace' => $card?->player->color_face ?? 0,
            'colorBody' => $card?->player->color_body ?? 0,
            'colorLimb' => $card?->player->color_limb ?? 0,
            // Waddamburo's dan costume needs a displayed, server-verified rank (the costume draws that rank).
            'danCostumeLocked' => $danCostumeLocked,
            // Waddamburo's unlock mode, and the costumes it keeps locked (bought in the reward shop to unlock).
            'isWaddamburo' => $request->attributes->get('taikoVersionIsWaddamburo') === true,
            'earnedOnly' => $card !== null && app(WaddamburoUnlocks::class)->earnedOnly($card->player),
            'lockedCostumes' => (object) $lockedCostumes,
            'hasLockedPresetItems' => $visiblePresets !== $presets,
            'status' => $request->session()->get('status'),
        ]);
    }

    public function update(CostumeRequest $request): RedirectResponse
    {
        $version = $request->attributes->get('taikoGameVersion');
        $card = GameCard::query()
            ->whereHas('player', fn ($query) => $query->where('user_id', $request->user()->id))
            ->with('player')
            ->first();

        if (! $version instanceof TaikoGameVersion || ! $version->supportsCostumeSlots()) {
            abort(404);
        }

        if ($card !== null) {
            $cosmetic = PlayerCosmetic::resolve($card->player->baid, $request->attributes->get('cosmeticVersion'));

            /** @var array<int, array<string, mixed>> $rawPresets */
            $rawPresets = $request->validated('presets');
            $presets = [];
            foreach ($rawPresets as $set) {
                $presets[] = array_map(
                    fn (string $key): int => (int) ($set[$key] ?? 0),
                    array_combine(PlayerCosmetic::PRESET_KEYS, PlayerCosmetic::PRESET_KEYS)
                );
            }

            if ($request->attributes->get('taikoVersionIsWaddamburo') === true) {
                $danCostumeLocked = ! $this->hasDanRank($card->player);
                if ($danCostumeLocked && in_array(PlayerCosmetic::DAN_COSTUME, array_column($presets, 'costume_1'), true)) {
                    throw ValidationException::withMessages(['presets' => __('The dan costume needs a cleared dan rank displayed on your profile.')]);
                }

                $locked = app(WaddamburoUnlocks::class)->locked($card->player);
                $savedPresets = $cosmetic->normalizedPresets();
                foreach ($presets as $index => $preset) {
                    if ($preset !== WaddamburoUnlocks::visibleCostume($preset, $locked, $danCostumeLocked)) {
                        throw ValidationException::withMessages(['presets' => __('That costume is not unlocked yet.')]);
                    }

                    $saved = $savedPresets[$index];
                    $visible = WaddamburoUnlocks::visibleCostume($saved, $locked, $danCostumeLocked);
                    // Keep hidden choices when the submitted part matches what the editor displayed.
                    $presets[$index] = array_replace($saved, array_diff_assoc($preset, $visible));
                }
            }

            $active = (int) $request->validated('active_preset');
            $cosmetic->costume_presets = $presets;
            $cosmetic->active_costume_preset = $active;

            // Mirror the active preset into the equipped costume_1..5 columns the
            // BAID response sends as the current outfit.
            foreach ($presets[$active] as $key => $value) {
                $cosmetic->{$key} = $value;
            }

            $cosmetic->save();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Costume updated.')]);

        return to_route('costumes.edit');
    }

    private function hasDanRank(?Player $player): bool
    {
        return $player !== null && app(WaddamburoDanRank::class)->selected($player) !== null;
    }

    /**
     * A version's costume choices by slot (kigurumi, head, body, face, puchi), each id with its name: the ids this
     * version has (database/data/costume-ids.json), named from Nijiiro's word list (costume-names.json, English ours;
     * "#id" when unnamed). Null when the version has none listed.
     *
     * @return array<string, list<array{id: int, name: string}>>|null
     */
    public static function choices(?TaikoGameVersion $version): ?array
    {
        $read = fn (string $file): array => File::exists($path = database_path("data/{$file}")) ? json_decode(File::get($path), true) : [];
        $ids = $version instanceof TaikoGameVersion ? ($read('costume-ids.json')[$version->value] ?? null) : null;
        if ($ids === null) {
            return null;
        }
        $names = array_replace_recursive($read('costume-names.json'), $read('costume-names.en.json'));

        $choices = [];
        foreach ($ids as $slot => $slotIds) {
            $choices[$slot] = array_map(fn (int $id): array => ['id' => $id, 'name' => $names[$slot][(string) $id] ?? "#{$id}"], $slotIds);
        }

        return $choices;
    }
}
