<script module lang="ts">
    import { taikoRouteParam as taikoRouteParamForLayout } from '@/lib/taiko-version';
    import { edit } from '@/routes/costumes';

    export const layout = {
        wide: true,
        breadcrumbs: [
            {
                title: 'DonChan',
                href: edit(taikoRouteParamForLayout()),
            },
        ],
    };
</script>

<script lang="ts">
    import { Form } from '@inertiajs/svelte';
    import CostumeController from '@/actions/App/Http/Controllers/Settings/CostumeController';
    import CustomizeController from '@/actions/App/Http/Controllers/Settings/CustomizeController';
    import WaddamburoUnlockModeController from '@/actions/App/Http/Controllers/WaddamburoUnlockModeController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { romajiToHiragana } from '@/lib/romaji';
    import { taikoRouteParam } from '@/lib/taiko-version';

    type ColorTab = 'face' | 'body' | 'limb';
    // A costume as the site lists it: its id and name (no game art here).
    type Choice = { id: number; name: string };
    type Preset = {
        costume_1: number;
        costume_2: number;
        costume_3: number;
        costume_5: number;
        costume_4: number;
    };
    type TitlePlate = {
        id: number;
        label: string;
        backgroundClass: string;
    };
    type OfficialTitle = {
        id: number;
        name: string;
        plate: number;
    };

    const TITLE_PLATES: TitlePlate[] = [
        {
            id: 0,
            label: 'Wood',
            backgroundClass:
                'bg-[repeating-linear-gradient(0deg,#d58a2c_0px,#d58a2c_2px,#efa94f_2px,#efa94f_5px)]',
        },
        {
            id: 1,
            label: 'Rainbow',
            backgroundClass:
                'bg-[linear-gradient(90deg,#ff5571_0%,#ffad4c_18%,#ffe85e_35%,#67d885_53%,#62b8ff_70%,#b67cff_86%,#ff69cc_100%)]',
        },
        {
            id: 2,
            label: 'Gold',
            backgroundClass:
                'bg-[linear-gradient(90deg,#bf6500_0%,#ffc322_20%,#fff2a4_48%,#f6b400_73%,#ad5000_100%)]',
        },
        {
            id: 3,
            label: 'Purple',
            backgroundClass:
                'bg-[linear-gradient(90deg,#8119d4_0%,#c85cff_22%,#f0b1ff_50%,#bc4cf3_76%,#7011bd_100%)]',
        },
    ];

    const COLORS: string[] = [
        '#f94729',
        '#68c0c1',
        '#dd1400',
        '#f8f1df',
        '#019587',
        '#00bf86',
        '#00ff99',
        '#65ffc3',
        '#ffffff',
        '#690001',
        '#fe0000',
        '#ff6a65',
        '#feb2b4',
        '#00bbc2',
        '#00f7ff',
        '#66fafe',
        '#b4feff',
        '#e4e4e4',
        '#993900',
        '#ff5f01',
        '#ff9e79',
        '#fecfb3',
        '#024f95',
        '#0088fe',
        '#68b8ff',
        '#b3dbff',
        '#b9b9b9',
        '#b37802',
        '#ffaa00',
        '#ffcc67',
        '#fee2b3',
        '#000d80',
        '#0119ff',
        '#6774ff',
        '#b3baff',
        '#858585',
        '#b49b01',
        '#ffdd00',
        '#ffff00',
        '#feff71',
        '#2b0181',
        '#5600ff',
        '#9966ff',
        '#ccb4ff',
        '#505050',
        '#39a102',
        '#77c800',
        '#b3ff00',
        '#ddff8c',
        '#62007e',
        '#c600ff',
        '#df69fe',
        '#edb3ff',
        '#232323',
        '#006600',
        '#02b900',
        '#00ff00',
        '#89ff9e',
        '#990158',
        '#ff0097',
        '#ff67be',
        '#ffb4df',
        '#000000',
    ];

    const COLOR_IDS = Array.from({ length: 63 }, (_, index) => index);
    const COLOR_TABS: { key: ColorTab; label: string; field: string }[] = [
        { key: 'face', label: 'Face', field: 'color_face' },
        { key: 'body', label: 'Body', field: 'color_body' },
        { key: 'limb', label: 'Limb', field: 'color_limb' },
    ];

    const SLOTS: { key: string; label: string; field: keyof Preset }[] = [
        { key: 'kigurumi', label: 'Full body', field: 'costume_1' },
        { key: 'body', label: 'Body', field: 'costume_3' },
        { key: 'head', label: 'Head', field: 'costume_2' },
        { key: 'face', label: 'Make', field: 'costume_4' },
        { key: 'puchi', label: 'Puchi-chara', field: 'costume_5' },
    ];

    let {
        supported = true,
        supportsTitlePlates = false,
        hasAccessCode,
        versionLabel = '',
        costumes = null,
        presets,
        activePreset = 0,
        mydonName = '',
        showDonChanName = true,
        title = '',
        titlePlateId = 0,
        officialTitles = [],
        officialTitleId = 0,
        colorFace = 0,
        colorBody = 0,
        colorLimb = 0,
        danCostumeLocked = false,
        isWaddamburo = false,
        earnedOnly = false,
        titleParts = null,
        lockedCostumes = {},
        hasLockedPresetItems = false,
    }: {
        supported?: boolean;
        supportsTitlePlates?: boolean;
        hasAccessCode: boolean;
        versionLabel?: string;
        // Null: Waddamburo, whose costumes are changed in the game.
        costumes?: Record<string, Choice[]> | null;
        presets: Preset[];
        activePreset?: number;
        mydonName?: string;
        showDonChanName?: boolean;
        title?: string;
        titlePlateId?: number;
        officialTitles?: OfficialTitle[];
        officialTitleId?: number;
        colorFace?: number;
        colorBody?: number;
        colorLimb?: number;
        danCostumeLocked?: boolean;
        isWaddamburo?: boolean;
        earnedOnly?: boolean;
        titleParts?: {
            owned: { key: string; text: string; banner: string }[];
            connectors: string[];
            banners: { key: string; name: string }[];
        } | null;
        // "Only what I earned": costume ids by slot that are not bought yet.
        lockedCostumes?: Record<string, number[]>;
        hasLockedPresetItems?: boolean;
    } = $props();

    // Green's dan costume (Full body 36): Waddamburo draws the model of the displayed dan rank.
    const DAN_COSTUME = 36;
    const isDanLocked = (slotKey: string, id: number): boolean =>
        danCostumeLocked && slotKey === 'kigurumi' && id === DAN_COSTUME;
    const isUnearned = (slotKey: string, id: number): boolean =>
        lockedCostumes[slotKey]?.includes(id) ?? false;
    const isLocked = (slotKey: string, id: number): boolean =>
        isDanLocked(slotKey, id) || isUnearned(slotKey, id);

    let donChanName = $state(mydonName);
    let donChanTitle = $derived(title);
    let selectedTitlePlateId = $derived(titlePlateId > 3 ? 0 : titlePlateId);
    let selectedOfficialTitleId = $derived(officialTitleId);
    let selectedFace = $state(colorFace);
    let selectedBody = $state(colorBody);
    let selectedLimb = $state(colorLimb);
    let activeColorTab = $state<ColorTab>('face');

    let sets = $state<Preset[]>(presets.map((p) => ({ ...p })));
    let worn = $state(activePreset);
    let editIndex = $state(activePreset);

    const availableSlots = $derived(
        SLOTS.filter((s) => (costumes?.[s.key] ?? []).length > 0),
    );

    const current = $derived(sets[editIndex]);

    function updateDonChanName(event: Event): void {
        donChanName = (event.currentTarget as HTMLInputElement).value;
    }

    function transliterateDonChanName(): void {
        donChanName = romajiToHiragana(donChanName);
    }

    function updateDonChanTitle(event: Event): void {
        donChanTitle = (event.currentTarget as HTMLInputElement).value;
    }

    // Donder Hiroba's title parts editor: part + connector + part (an empty part is "").
    let partFirst = $state('');
    let partConnector = $state(0);
    let partSecond = $state('');
    let partBanner = $state('');
    const partChoices = $derived(
        (titleParts?.owned ?? []).filter(
            (part) => partBanner === '' || part.banner === partBanner,
        ),
    );
    const partText = (key: string): string =>
        titleParts?.owned.find((part) => part.key === key)?.text ?? '';
    const partsTitle = $derived.by(() => {
        const connector = titleParts?.connectors[partConnector] ?? '';
        const middle =
            connector === '(なし)'
                ? ''
                : connector === '(スペース)'
                  ? '　'
                  : connector;

        return (partText(partFirst) + middle + partText(partSecond)).trim();
    });

    // An official title's plate past the custom ones is Nijiiro's.
    const NIJIIRO_PLATE: TitlePlate = {
        id: 4,
        label: 'Nijiiro',
        backgroundClass:
            'bg-[linear-gradient(90deg,#12a5a5_0%,#7ff0e4_50%,#12a5a5_100%)]',
    };

    function titlePlateById(id: number): TitlePlate {
        return (
            TITLE_PLATES.find((plate) => plate.id === id) ??
            (id > 3 ? NIJIIRO_PLATE : TITLE_PLATES[0]!)
        );
    }

    const selectedTitlePlate = $derived(titlePlateById(selectedTitlePlateId));
    const selectedOfficialTitle = $derived(
        officialTitles.find(
            (officialTitle) => officialTitle.id === selectedOfficialTitleId,
        ),
    );
    const selectedOfficialTitlePlate = $derived(
        titlePlateById(selectedOfficialTitle?.plate ?? 0),
    );

    function selectedColor(key: ColorTab): number {
        if (key === 'body') {
            return selectedBody;
        }

        if (key === 'limb') {
            return selectedLimb;
        }

        return selectedFace;
    }

    function selectColor(key: ColorTab, colorId: number): void {
        if (key === 'body') {
            selectedBody = colorId;

            return;
        }

        if (key === 'limb') {
            selectedLimb = colorId;

            return;
        }

        selectedFace = colorId;
    }

    function slotItems(key: string): Choice[] {
        return costumes?.[key] ?? [];
    }
</script>

<AppHead title="DonChan" />

<h1 class="sr-only">DonChan</h1>

<div class="flex w-full max-w-5xl flex-col space-y-10">
    <Heading
        variant="small"
        title="DonChan"
        description="Manage your DonChan {showDonChanName
            ? 'name, '
            : ''}title, colors, and costume presets for {versionLabel}."
    />

    {#if !supported}
        <div class="rounded-lg border border-amber-200 bg-amber-50 p-4">
            <p class="text-sm text-amber-800">
                DonChan costume customization isn't available in {versionLabel}.
                The costume slot system (body / head / makeup) was introduced in
                Momoiro — switch to a newer version to edit your DonChan.
            </p>
        </div>
    {:else if !hasAccessCode}
        <div class="rounded-lg border border-amber-200 bg-amber-50 p-4">
            <p class="text-sm text-amber-800">
                Link your Banapassport access code in the Profile settings to
                customize your DonChan.
            </p>
        </div>
    {:else}
        <div class="grid gap-8">
            <div class="flex min-w-0 flex-col space-y-10">
                {#if isWaddamburo && hasAccessCode}
                    <section class="w-full space-y-4">
                        <Heading
                            variant="small"
                            title="Unlocks"
                            description="Unlock everything, or only what you earned as in Green: the reward shop's songs and costumes until you buy them, the AI battle rewards until you reach their win counts, and what Green's titles give until you earn the title (in Waddamburo or on a real cabinet). Custom songs are never locked."
                        />
                        <Form
                            {...WaddamburoUnlockModeController.update.form(
                                taikoRouteParam(),
                            )}
                            options={{ preserveScroll: true }}
                            onSuccess={({ props }) => {
                                sets = (props.presets as Preset[]).map(
                                    (preset) => ({ ...preset }),
                                );
                                worn = props.activePreset as number;
                            }}
                        >
                            {#snippet children({ processing })}
                                <input
                                    type="hidden"
                                    name="earned_only"
                                    value={earnedOnly ? '0' : '1'}
                                />
                                <div class="flex items-center gap-4">
                                    <span class="text-sm"
                                        >{earnedOnly
                                            ? 'Only what I earned'
                                            : 'Unlock everything'}</span
                                    >
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        disabled={processing}
                                        data-test="unlock-mode-button"
                                    >
                                        {earnedOnly
                                            ? 'Unlock everything'
                                            : 'Only what I earned'}
                                    </Button>
                                </div>
                            {/snippet}
                        </Form>
                    </section>
                {/if}
                {#if !showDonChanName}
                    <p class="text-sm text-muted-foreground">
                        {versionLabel} shows your public display name, set in your
                        Profile settings.
                    </p>
                {:else}
                    <section class="w-full space-y-4">
                        <Heading
                            variant="small"
                            title="Name"
                            description="Change the name shown for your DonChan."
                        />

                        <Form
                            {...CustomizeController.updateName.form(
                                taikoRouteParam(),
                            )}
                            class="space-y-6"
                            options={{ preserveScroll: true }}
                        >
                            {#snippet children({ errors, processing })}
                                <div class="grid max-w-md gap-2">
                                    <Label for="mydon_name">DonChan name</Label>
                                    <Input
                                        id="mydon_name"
                                        name="mydon_name"
                                        value={donChanName}
                                        oninput={updateDonChanName}
                                        onblur={transliterateDonChanName}
                                        required
                                        autocomplete="off"
                                        placeholder="donchan → どんちゃん"
                                        aria-describedby="mydon-name-help"
                                    />
                                    <div
                                        id="mydon-name-help"
                                        class="flex items-start justify-between gap-4 text-sm text-muted-foreground"
                                    >
                                        <p>
                                            Up to 5 hiragana. Romaji is
                                            converted when you leave the field.
                                        </p>
                                        <span class="shrink-0"
                                            >{Array.from(donChanName)
                                                .length}/5</span
                                        >
                                    </div>
                                    <InputError message={errors.mydon_name} />
                                </div>

                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-test="update-donchan-name-button"
                                >
                                    Save name
                                </Button>
                            {/snippet}
                        </Form>
                    </section>
                {/if}

                <section class="w-full space-y-4">
                    <Heading
                        variant="small"
                        title="Title"
                        description="Choose a custom or official title for {versionLabel}."
                    />

                    {#if isWaddamburo && earnedOnly && titleParts}
                        <Form
                            {...CustomizeController.updateTitleParts.form(
                                taikoRouteParam(),
                            )}
                            class="space-y-6 rounded-lg border p-4"
                            options={{ preserveScroll: true }}
                        >
                            {#snippet children({ processing })}
                                <div>
                                    <h3 class="font-medium">
                                        Title from parts
                                    </h3>
                                    <p class="text-sm text-muted-foreground">
                                        As on Donder Hiroba: a part, a
                                        connector, a part. Parts come from the
                                        Katsu Medal gacha ({titleParts.owned
                                            .length} owned).
                                    </p>
                                </div>
                                <div class="grid max-w-md gap-2">
                                    <Label for="part_banner"
                                        >Show parts from</Label
                                    >
                                    <select
                                        id="part_banner"
                                        bind:value={partBanner}
                                        class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm"
                                    >
                                        <option value="">Every gacha</option>
                                        {#each titleParts.banners as banner (banner.key)}
                                            <option value={banner.key}
                                                >{banner.name}</option
                                            >
                                        {/each}
                                    </select>
                                </div>
                                <div class="grid max-w-md grid-cols-3 gap-2">
                                    <select
                                        name="first"
                                        bind:value={partFirst}
                                        aria-label="First part"
                                        class="h-9 rounded-md border border-input bg-transparent px-2 text-sm"
                                    >
                                        <option value="">(なし)</option>
                                        {#if partFirst && !partChoices.some((part) => part.key === partFirst)}
                                            <option value={partFirst}
                                                >{partText(partFirst)}</option
                                            >
                                        {/if}
                                        {#each partChoices as part (part.key)}
                                            <option value={part.key}
                                                >{part.text}</option
                                            >
                                        {/each}
                                    </select>
                                    <select
                                        name="connector"
                                        bind:value={partConnector}
                                        aria-label="Connector"
                                        class="h-9 rounded-md border border-input bg-transparent px-2 text-sm"
                                    >
                                        {#each titleParts.connectors as connector, index (index)}
                                            <option value={index}
                                                >{connector}</option
                                            >
                                        {/each}
                                    </select>
                                    <select
                                        name="second"
                                        bind:value={partSecond}
                                        aria-label="Second part"
                                        class="h-9 rounded-md border border-input bg-transparent px-2 text-sm"
                                    >
                                        <option value="">(なし)</option>
                                        {#if partSecond && !partChoices.some((part) => part.key === partSecond)}
                                            <option value={partSecond}
                                                >{partText(partSecond)}</option
                                            >
                                        {/if}
                                        {#each partChoices as part (part.key)}
                                            <option value={part.key}
                                                >{part.text}</option
                                            >
                                        {/each}
                                    </select>
                                </div>
                                <div class="grid max-w-md gap-2">
                                    <Label for="parts_titleplate_id"
                                        >Title plate background</Label
                                    >
                                    <select
                                        id="parts_titleplate_id"
                                        name="titleplate_id"
                                        bind:value={selectedTitlePlateId}
                                        class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm"
                                    >
                                        {#each TITLE_PLATES as plate (plate.id)}
                                            <option value={plate.id}
                                                >{plate.label} (ID {plate.id})</option
                                            >
                                        {/each}
                                    </select>
                                </div>
                                <div
                                    class="flex min-h-28 max-w-md items-center justify-center overflow-hidden rounded-md border bg-muted/30 p-4"
                                >
                                    <div
                                        class="relative flex aspect-[8.5/1] w-full max-w-72 items-center justify-center overflow-hidden rounded-full border-2 border-zinc-900 px-7 {selectedTitlePlate.backgroundClass}"
                                        role="img"
                                        aria-label="{selectedTitlePlate.label} title plate preview"
                                    >
                                        <span
                                            class="truncate text-center text-sm font-black text-zinc-950 sm:text-base"
                                            >{partsTitle ||
                                                'Title preview'}</span
                                        >
                                    </div>
                                </div>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-test="update-donchan-title-parts-button"
                                >
                                    Save title
                                </Button>
                            {/snippet}
                        </Form>
                    {:else}
                        <Form
                            {...CustomizeController.updateTitle.form(
                                taikoRouteParam(),
                            )}
                            class="space-y-6 rounded-lg border p-4"
                            options={{ preserveScroll: true }}
                        >
                            {#snippet children({ errors, processing })}
                                <div>
                                    <h3 class="font-medium">Custom title</h3>
                                    <p class="text-sm text-muted-foreground">
                                        Custom text and its plate are saved only
                                        for {versionLabel}.
                                    </p>
                                </div>

                                <div class="grid max-w-md gap-2">
                                    <Label for="title">Title text</Label>
                                    <Input
                                        id="title"
                                        name="title"
                                        value={donChanTitle}
                                        oninput={updateDonChanTitle}
                                        maxlength={20}
                                        autocomplete="off"
                                        placeholder="ほんのきもち"
                                        aria-describedby="title-help"
                                    />
                                    <p
                                        id="title-help"
                                        class="text-sm text-muted-foreground"
                                    >
                                        Leave it empty to remove this version's
                                        title.
                                    </p>
                                    <InputError message={errors.title} />
                                </div>

                                {#if supportsTitlePlates}
                                    <div class="grid max-w-md gap-2">
                                        <Label for="titleplate_id"
                                            >Title plate background</Label
                                        >
                                        <select
                                            id="titleplate_id"
                                            name="titleplate_id"
                                            bind:value={selectedTitlePlateId}
                                            class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
                                            aria-describedby="titleplate-help"
                                        >
                                            {#each TITLE_PLATES as plate (plate.id)}
                                                <option
                                                    value={plate.id}
                                                    class="bg-popover text-popover-foreground"
                                                >
                                                    {plate.label} (ID {plate.id})
                                                </option>
                                            {/each}
                                        </select>
                                        <p
                                            id="titleplate-help"
                                            class="text-sm text-muted-foreground"
                                        >
                                            These are the four backgrounds GEN 3
                                            accepts for custom text.
                                        </p>
                                        <InputError
                                            message={errors.titleplate_id}
                                        />
                                    </div>

                                    <div class="grid max-w-md gap-2">
                                        <span class="text-sm font-medium"
                                            >Preview</span
                                        >
                                        <div
                                            class="flex min-h-28 items-center justify-center overflow-hidden rounded-md border bg-muted/30 p-4"
                                        >
                                            <div
                                                class="relative flex aspect-[8.5/1] w-full max-w-72 items-center justify-center overflow-hidden rounded-full border-2 border-zinc-900 px-7 shadow-[inset_0_2px_0_rgba(255,255,255,0.7),inset_0_-2px_0_rgba(0,0,0,0.22),0_2px_0_rgba(0,0,0,0.2)] {selectedTitlePlate.backgroundClass}"
                                                role="img"
                                                aria-label="{selectedTitlePlate.label} title plate preview"
                                            >
                                                <span
                                                    class="truncate text-center text-sm font-black tracking-wide text-zinc-950 [text-shadow:0_1px_0_rgba(255,255,255,0.65)] sm:text-base"
                                                >
                                                    {donChanTitle ||
                                                        'Title preview'}
                                                </span>
                                            </div>
                                        </div>
                                        <p
                                            class="text-xs text-muted-foreground"
                                        >
                                            CSS approximation; the game renders
                                            its own background artwork.
                                        </p>
                                    </div>
                                {/if}

                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-test="update-donchan-title-button"
                                >
                                    Save custom title
                                </Button>
                            {/snippet}
                        </Form>
                    {/if}

                    {#if officialTitles.length > 0}
                        <Form
                            {...CustomizeController.updateOfficialTitle.form(
                                taikoRouteParam(),
                            )}
                            class="space-y-6 rounded-lg border p-4"
                            options={{ preserveScroll: true }}
                        >
                            {#snippet children({ errors, processing })}
                                <div>
                                    <h3 class="font-medium">Official title</h3>
                                    <p class="text-sm text-muted-foreground">
                                        Selecting one applies its exact text,
                                        unlock flag, and game-defined plate for {versionLabel}.
                                    </p>
                                </div>

                                <div class="grid max-w-md gap-2">
                                    <Label for="title_id">Title catalog</Label>
                                    <select
                                        id="title_id"
                                        name="title_id"
                                        bind:value={selectedOfficialTitleId}
                                        required
                                        class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
                                    >
                                        <option
                                            value={0}
                                            disabled
                                            class="bg-popover text-popover-foreground"
                                        >
                                            Choose an official title…
                                        </option>
                                        {#each officialTitles as officialTitle (officialTitle.id)}
                                            <option
                                                value={officialTitle.id}
                                                class="bg-popover text-popover-foreground"
                                            >
                                                #{officialTitle.id} — {officialTitle.name}
                                            </option>
                                        {/each}
                                    </select>
                                    <p class="text-sm text-muted-foreground">
                                        {officialTitles.length} titles are available
                                        in this version.
                                    </p>
                                    <InputError message={errors.title_id} />
                                </div>

                                {#if selectedOfficialTitle}
                                    <div class="grid max-w-md gap-2">
                                        <span class="text-sm font-medium"
                                            >Preview</span
                                        >
                                        <div
                                            class="flex min-h-28 items-center justify-center overflow-hidden rounded-md border bg-muted/30 p-4"
                                        >
                                            <div
                                                class="relative flex aspect-[8.5/1] w-full max-w-72 items-center justify-center overflow-hidden rounded-full border-2 border-zinc-900 px-7 shadow-[inset_0_2px_0_rgba(255,255,255,0.7),inset_0_-2px_0_rgba(0,0,0,0.22),0_2px_0_rgba(0,0,0,0.2)] {selectedOfficialTitlePlate.backgroundClass}"
                                                role="img"
                                                aria-label="{selectedOfficialTitlePlate.label} title plate preview"
                                            >
                                                <span
                                                    class="truncate text-center text-sm font-black tracking-wide text-zinc-950 [text-shadow:0_1px_0_rgba(255,255,255,0.65)] sm:text-base"
                                                >
                                                    {selectedOfficialTitle.name}
                                                </span>
                                            </div>
                                        </div>
                                        <p
                                            class="text-xs text-muted-foreground"
                                        >
                                            CSS approximation; the game renders
                                            its own background artwork.
                                        </p>
                                    </div>
                                {/if}

                                <Button
                                    type="submit"
                                    disabled={processing ||
                                        selectedOfficialTitleId === 0}
                                    data-test="update-official-donchan-title-button"
                                >
                                    Use official title
                                </Button>
                            {/snippet}
                        </Form>
                    {/if}
                </section>

                <section class="w-full space-y-4">
                    <Heading
                        variant="small"
                        title="Colors"
                        description="Change the Face, Body, and Limb colors saved to your Banapassport."
                    />

                    <p
                        class="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800"
                    >
                        Color settings are currently shared across all game
                        versions. Changing them here will update DonChan colors
                        everywhere, not only {versionLabel}.
                    </p>

                    <Form
                        {...CustomizeController.update.form(taikoRouteParam())}
                        class="space-y-6"
                        options={{ preserveScroll: true }}
                    >
                        {#snippet children({ errors, processing })}
                            <div
                                class="flex flex-wrap gap-1 rounded-lg bg-muted p-1"
                            >
                                {#each COLOR_TABS as tab (tab.key)}
                                    <button
                                        type="button"
                                        onclick={() =>
                                            (activeColorTab = tab.key)}
                                        class="flex-1 rounded-md px-3 py-1.5 text-sm font-medium transition-colors {activeColorTab ===
                                        tab.key
                                            ? 'bg-background text-foreground shadow-sm'
                                            : 'text-muted-foreground hover:text-foreground'}"
                                    >
                                        {tab.label}
                                    </button>
                                {/each}
                            </div>

                            {#each COLOR_TABS as tab (tab.key)}
                                {#if activeColorTab === tab.key}
                                    <div class="grid gap-3">
                                        <div class="flex items-center gap-3">
                                            <span class="text-sm font-medium"
                                                >{tab.label}</span
                                            >
                                            <div
                                                class="h-4 w-4 rounded border border-muted-foreground/20"
                                                style="background-color: {COLORS[
                                                    selectedColor(tab.key)
                                                ]}; border-color: {COLORS[
                                                    selectedColor(tab.key)
                                                ]};"
                                            ></div>
                                            <span
                                                class="text-xs text-muted-foreground"
                                            >
                                                ID: {selectedColor(tab.key)}
                                            </span>
                                        </div>

                                        <div
                                            class="grid grid-cols-[repeat(9,minmax(0,1fr))] gap-1"
                                        >
                                            {#each COLOR_IDS as colorId (colorId)}
                                                <button
                                                    type="button"
                                                    onclick={() =>
                                                        selectColor(
                                                            tab.key,
                                                            colorId,
                                                        )}
                                                    class="h-8 w-full rounded-md border-2 transition-[border-color] hover:scale-105"
                                                    style="background-color: {COLORS[
                                                        colorId
                                                    ]}; border-color: {colorId ===
                                                    selectedColor(tab.key)
                                                        ? 'currentColor'
                                                        : 'transparent'};"
                                                    title={String(colorId)}
                                                    aria-label="{tab.label} color {colorId}"
                                                ></button>
                                            {/each}
                                        </div>

                                        <InputError
                                            message={errors[tab.field]}
                                        />
                                    </div>
                                {/if}
                            {/each}

                            <input
                                type="hidden"
                                name="color_face"
                                value={selectedFace}
                            />
                            <input
                                type="hidden"
                                name="color_body"
                                value={selectedBody}
                            />
                            <input
                                type="hidden"
                                name="color_limb"
                                value={selectedLimb}
                            />

                            <Button
                                type="submit"
                                disabled={processing}
                                data-test="update-customization-button"
                                >Save colors</Button
                            >
                        {/snippet}
                    </Form>
                </section>

                <section class="w-full space-y-4">
                    <Heading
                        variant="small"
                        title="Costumes"
                        description="Set up your three costume presets for {versionLabel}."
                    />

                    {#if costumes === null}
                        <p class="text-sm text-muted-foreground">
                            Change Don-chan's costumes, presets and profile
                            picture in Waddamburo: Online Play › TaikOnline.
                        </p>
                    {:else}
                        <Form
                            {...CostumeController.update.form(
                                taikoRouteParam(),
                            )}
                            class="space-y-6"
                            options={{ preserveScroll: true }}
                        >
                            {#snippet children({ errors, processing })}
                                {#if hasLockedPresetItems}
                                    <p class="text-sm text-muted-foreground">
                                        Locked items are hidden. Your saved
                                        choices are kept unless you replace
                                        them.
                                    </p>
                                {/if}
                                <div class="grid gap-2">
                                    <div class="flex items-center gap-2">
                                        {#each sets as _set, i (i)}
                                            <button
                                                type="button"
                                                onclick={() => (editIndex = i)}
                                                class="flex-1 rounded-md border-2 px-3 py-2 text-sm font-medium transition-colors {editIndex ===
                                                i
                                                    ? 'border-primary bg-muted'
                                                    : 'border-transparent bg-muted/40 hover:bg-muted/70'}"
                                            >
                                                Preset {i + 1}
                                                {#if worn === i}
                                                    <span
                                                        class="ml-1 text-xs text-primary"
                                                        >worn</span
                                                    >
                                                {/if}
                                            </button>
                                        {/each}
                                    </div>
                                    {#if worn !== editIndex}
                                        <button
                                            type="button"
                                            onclick={() => (worn = editIndex)}
                                            class="self-start text-xs text-muted-foreground underline hover:text-foreground"
                                        >
                                            Wear this preset
                                        </button>
                                    {/if}
                                </div>

                                <div class="grid gap-4 sm:grid-cols-2">
                                    {#each availableSlots as slot (slot.key)}
                                        <div class="grid gap-2">
                                            <Label for="costume-{slot.key}"
                                                >{slot.label}</Label
                                            >
                                            <select
                                                id="costume-{slot.key}"
                                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs"
                                                bind:value={current[slot.field]}
                                            >
                                                {#each slotItems(slot.key) as item (item.id)}
                                                    <option
                                                        value={item.id}
                                                        disabled={isLocked(
                                                            slot.key,
                                                            item.id,
                                                        )}
                                                        >{item.name}{isDanLocked(
                                                            slot.key,
                                                            item.id,
                                                        )
                                                            ? ' (clear a dan course to unlock)'
                                                            : isUnearned(
                                                                    slot.key,
                                                                    item.id,
                                                                )
                                                              ? ' (not earned yet)'
                                                              : ''}</option
                                                    >
                                                {/each}
                                            </select>
                                        </div>
                                    {/each}
                                </div>

                                {#if current.costume_1 !== 0}
                                    <p
                                        class="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800"
                                    >
                                        A Full body costume is set in this
                                        preset and overrides Body, Head and Make
                                        in game (Puchi-chara still shows). Set
                                        Full body to Plain Don to show them.
                                    </p>
                                {/if}

                                <input
                                    type="hidden"
                                    name="active_preset"
                                    value={worn}
                                />
                                {#each sets as set, i (i)}
                                    {#each SLOTS as slot (slot.key)}
                                        <input
                                            type="hidden"
                                            name="presets[{i}][{slot.field}]"
                                            value={set[slot.field]}
                                        />
                                    {/each}
                                {/each}

                                <div aria-live="polite">
                                    {#each Object.values(errors) as message (message)}
                                        <InputError {message} />
                                    {/each}
                                </div>

                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-test="update-costumes-button"
                                >
                                    Save costumes
                                </Button>
                            {/snippet}
                        </Form>
                    {/if}
                </section>
            </div>
        </div>
    {/if}
</div>
