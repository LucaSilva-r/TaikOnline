<script lang="ts">
    import AppHead from '@/components/AppHead.svelte';
    import AppLogoIcon from '@/components/AppLogoIcon.svelte';
    import SideModeAccordion from '@/components/SideModeAccordion.svelte';
    import SongCard from '@/components/SongCard.svelte';
    import type { SongCardEntry } from '@/components/SongCard.svelte';
    import { Progress } from '@/components/ui/progress';
    import { taikoRouteParam } from '@/lib/taiko-version';
    import { toUrl } from '@/lib/utils';
    import songRoutes from '@/routes/songs';

    let {
        hasPlayer,
        event,
        tickets,
        songs,
    }: {
        hasPlayer: boolean;
        event: {
            key: string;
            name: string;
            starts_at: string;
            ends_at: string;
        };
        tickets: number;
        songs: SongCardEntry[];
    } = $props();

    const day = (iso: string) =>
        new Date(iso).toLocaleDateString(undefined, {
            month: 'short',
            day: 'numeric',
        });
    // A run ends at the start of ends_at's day: its last day is the one before.
    const lastDay = (iso: string) =>
        day(new Date(new Date(iso).getTime() - 86_400_000).toISOString());
    // The run's progress in the visitor's own time zone, refreshed every minute.
    let now = $state(Date.now());
    $effect(() => {
        const timer = setInterval(() => (now = Date.now()), 60_000);

        return () => clearInterval(timer);
    });
    const startsAt = $derived(new Date(event.starts_at).getTime());
    const endsAt = $derived(new Date(event.ends_at).getTime());
    const progress = $derived(
        Math.min(1, Math.max(0, (now - startsAt) / (endsAt - startsAt))),
    );
    const endLabel = $derived(
        new Date(endsAt).toLocaleString(undefined, {
            weekday: 'short',
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        }),
    );
    const left = $derived.by(() => {
        const minutes = Math.max(0, Math.round((endsAt - now) / 60_000));
        const days = Math.floor(minutes / 1440);
        const hours = Math.floor((minutes % 1440) / 60);

        return days > 0
            ? `${days} day${days === 1 ? '' : 's'} ${hours} h left`
            : hours > 0
              ? `${hours} h ${minutes % 60} min left`
              : `${minutes % 60} min left`;
    });
</script>

<AppHead title="Events" />

<section class="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-8">
    <header
        class="overflow-hidden rounded-lg border bg-card text-card-foreground"
    >
        <div
            class="flex flex-wrap items-center justify-between gap-5 p-5 sm:p-6"
        >
            <div class="max-w-2xl">
                <h1 class="text-3xl font-semibold tracking-tight">Events</h1>
            </div>
            {#if hasPlayer}
                <div
                    class="border-l-2 border-primary pl-4"
                    data-test="event-tickets"
                >
                    <p class="text-sm text-muted-foreground">Tickets</p>
                    <p class="text-2xl font-semibold tabular-nums">
                        {tickets.toLocaleString()}
                    </p>
                </div>
            {:else}
                <p class="text-sm text-muted-foreground">
                    Link a card to earn tickets.
                </p>
            {/if}
        </div>
    </header>

    <p class="max-w-3xl text-sm text-muted-foreground">
        Green's collab campaigns come round in turn, two weeks each. While one
        runs, every Waddamburo song you play with your card from its event
        folder earns a ticket (normal play or AI battle). Exchange tickets for
        its puchi charas in Waddamburo (Online Play › TaikOnline › Event);
        unspent tickets wait for the campaign's next run, and what you exchange
        stays yours.
    </p>

    <div class="grid gap-3">
        <SideModeAccordion
            class="rounded-lg"
            open
            title={event.name}
            description={`Now until ${lastDay(event.ends_at)} · ${songs.length} songs`}
        >
            {#snippet icon()}
                <AppLogoIcon class="size-7" />
            {/snippet}
            <div class="space-y-6 p-4 sm:p-5">
                <div class="space-y-1.5">
                    <Progress
                        class="h-2"
                        value={Math.round(progress * 100)}
                        aria-label="Event progress"
                    />
                    <div
                        class="flex flex-wrap justify-between gap-x-4 text-xs text-muted-foreground"
                    >
                        <span>Ends {endLabel} (your time)</span>
                        <span class="tabular-nums">{left}</span>
                    </div>
                </div>

                <section class="space-y-3">
                    <h3 class="text-base font-semibold">
                        Songs <span class="text-sm text-muted-foreground"
                            >({songs.length})</span
                        >
                    </h3>
                    <div
                        class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3"
                    >
                        {#each songs as song (song.id)}
                            <SongCard
                                {song}
                                href={toUrl(
                                    songRoutes.show({
                                        ...taikoRouteParam(),
                                        song: song.id,
                                    }),
                                )}
                            />
                        {/each}
                    </div>
                </section>
            </div>
        </SideModeAccordion>
    </div>
</section>
