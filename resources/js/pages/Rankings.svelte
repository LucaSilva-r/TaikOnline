<script lang="ts">
    import AppHead from '@/components/AppHead.svelte';
    import DanRankTag from '@/components/DanRankTag.svelte';
    import {
        Avatar,
        AvatarFallback,
        AvatarImage,
    } from '@/components/ui/avatar';
    import { getInitials } from '@/lib/initials';
    import { taikoRouteParam } from '@/lib/taiko-version';
    import { toUrl } from '@/lib/utils';
    import { show as boardShow } from '@/routes/board';
    import { Link, page as inertiaPage } from '@inertiajs/svelte';
    import ChevronUp from 'lucide-svelte/icons/chevron-up';
    import ChevronDown from 'lucide-svelte/icons/chevron-down';
    import Crown from 'lucide-svelte/icons/crown';
    import Minus from 'lucide-svelte/icons/minus';
    import Trophy from 'lucide-svelte/icons/trophy';

    type CrownCounts = {
        none: number;
        clear: number;
        gold: number;
        dondaful: number;
    };

    type RankingEntry = {
        rank: number;
        rank_change: number | null;
        user_id: number;
        player_name: string;
        avatar: string | null;
        total_score: number;
        /** Waddamburo only. */
        pp?: number;
        ranked_song_count: number;
        precision: number;
        crown_counts: CrownCounts;
    };

    let {
        gameVersion,
        entries,
        own = null,
        pages,
        by = 'score',
    }: {
        gameVersion: { value: string; label: string };
        entries: RankingEntry[];
        own?: RankingEntry | null;
        pages: { current: number; last: number; total: number };
        by?: 'pp' | 'score';
    } = $props();

    const taikoParam = taikoRouteParam();
    const numberFormatter = new Intl.NumberFormat('en-US');

    function formatPrecision(value: number): string {
        return `${value.toFixed(2)}%`;
    }

    function boardUrl(userId: number): string {
        return toUrl(boardShow({ ...taikoParam, user: userId }));
    }

    function rankingsUrl(order: 'pp' | 'score', page = 1): string {
        const query = new URLSearchParams();

        if (order === 'score' && inertiaPage.props.by) {
            query.set('by', 'score');
        }

        if (page > 1) {
            query.set('page', String(page));
        }

        const search = query.toString();

        return inertiaPage.url.split('?')[0] + (search ? `?${search}` : '');
    }

    /** Gold / silver / bronze styling for the podium, accent tint elsewhere. */
    function rankBadgeClass(rank: number): string {
        if (rank === 1) {
            return 'bg-gradient-to-br from-amber-300 to-yellow-500 text-amber-950 shadow-sm shadow-amber-500/30';
        }
        if (rank === 2) {
            return 'bg-gradient-to-br from-slate-200 to-slate-400 text-slate-800 shadow-sm shadow-slate-400/30';
        }
        if (rank === 3) {
            return 'bg-gradient-to-br from-orange-300 to-amber-700 text-orange-950 shadow-sm shadow-orange-700/30';
        }
        return 'bg-muted text-muted-foreground';
    }
</script>

<AppHead title="Rankings" />

{#snippet row(entry: RankingEntry)}
    <div
        class="grid grid-cols-[3rem_1fr_auto] items-center gap-3 px-4 py-3 transition-colors hover:bg-muted/40 sm:grid-cols-[3.5rem_1fr_5.5rem_6rem_8rem_repeat(3,4rem)] {entry.rank <=
        3
            ? 'bg-[var(--taiko-accent-soft)]'
            : ''}"
    >
        <!-- Rank + movement -->
        <div class="flex items-center gap-1.5">
            <span
                class="flex size-7 items-center justify-center rounded-md text-xs font-bold tabular-nums {rankBadgeClass(
                    entry.rank,
                )}"
            >
                {entry.rank}
            </span>
            {#if entry.rank_change !== null && entry.rank_change > 0}
                <span
                    class="flex items-center text-xs font-medium text-emerald-500"
                >
                    <ChevronUp class="size-3.5" />
                    {entry.rank_change}
                </span>
            {:else if entry.rank_change !== null && entry.rank_change < 0}
                <span
                    class="flex items-center text-xs font-medium text-red-500"
                >
                    <ChevronDown class="size-3.5" />
                    {Math.abs(entry.rank_change)}
                </span>
            {:else}
                <span class="text-muted-foreground/40">
                    <Minus class="size-3" />
                </span>
            {/if}
        </div>

        <!-- Player -->
        <Link
            href={boardUrl(entry.user_id)}
            class="flex min-w-0 items-center gap-3"
        >
            <Avatar
                class="size-9 border-2 {entry.rank === 1
                    ? 'border-amber-400'
                    : entry.rank === 2
                      ? 'border-slate-300'
                      : entry.rank === 3
                        ? 'border-orange-400'
                        : 'border-transparent'} bg-muted"
            >
                {#if entry.avatar}
                    <AvatarImage
                        src={entry.avatar}
                        alt={entry.player_name}
                        class="object-cover"
                    />
                {:else}
                    <AvatarFallback class="text-xs font-semibold">
                        {getInitials(entry.player_name)}
                    </AvatarFallback>
                {/if}
            </Avatar>
            <DanRankTag userId={entry.user_id} size="compact" />
            <span class="truncate font-medium hover:underline">
                {entry.player_name}
            </span>
        </Link>

        <!-- Precision -->
        <span
            class="hidden text-right font-medium tabular-nums text-[var(--taiko-accent-label)] sm:block"
        >
            {formatPrecision(entry.precision)}
        </span>

        <!-- Charts -->
        <span
            class="hidden text-right tabular-nums text-muted-foreground sm:block"
        >
            {numberFormatter.format(entry.ranked_song_count)}
        </span>

        <!-- What the standings go by -->
        <span class="text-right font-semibold tabular-nums">
            {by === 'pp'
                ? `${numberFormatter.format(Math.round(entry.pp ?? 0))} pp`
                : numberFormatter.format(entry.total_score)}
        </span>

        <!-- Crowns -->
        <span
            class="hidden text-right tabular-nums sm:block {entry.crown_counts
                .dondaful > 0
                ? 'font-medium text-fuchsia-500'
                : 'text-muted-foreground/40'}"
        >
            {numberFormatter.format(entry.crown_counts.dondaful)}
        </span>
        <span
            class="hidden text-right tabular-nums sm:block {entry.crown_counts
                .gold > 0
                ? 'font-medium text-amber-500'
                : 'text-muted-foreground/40'}"
        >
            {numberFormatter.format(entry.crown_counts.gold)}
        </span>
        <span
            class="hidden text-right tabular-nums sm:block {entry.crown_counts
                .clear > 0
                ? 'font-medium text-sky-500'
                : 'text-muted-foreground/40'}"
        >
            {numberFormatter.format(entry.crown_counts.clear)}
        </span>
    </div>
{/snippet}

{#snippet pageLink(page: number, label: string)}
    <Link
        href={rankingsUrl(by, page)}
        class="inline-flex h-8 items-center justify-center rounded-md border bg-background px-3 text-sm font-medium hover:bg-accent hover:text-accent-foreground"
    >
        {label}
    </Link>
{/snippet}

<section class="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-8">
    <div
        class="relative overflow-hidden rounded-xl border bg-gradient-to-br from-[var(--taiko-accent-soft)] via-card to-card px-6 py-7"
    >
        <div
            class="pointer-events-none absolute -right-8 -top-10 size-40 rounded-full bg-[var(--taiko-accent)] opacity-15 blur-3xl"
        ></div>
        <div class="relative flex items-center gap-4">
            <div
                class="flex size-12 items-center justify-center rounded-xl bg-primary text-primary-foreground shadow-md"
            >
                <Trophy class="size-6" />
            </div>
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Rankings</h1>
                <p class="text-sm text-muted-foreground">
                    Global player standings ·
                    <span class="font-medium text-[var(--taiko-accent-label)]">
                        {gameVersion.label}
                    </span>
                </p>
            </div>
        </div>
    </div>

    {#if inertiaPage.props.by}
        <nav class="flex flex-wrap items-center gap-3" aria-label="Rank by">
            <div class="inline-flex rounded-md border bg-card p-1">
                {#each [{ order: 'pp', label: 'Performance' }, { order: 'score', label: 'Total score' }] as const as tab (tab.order)}
                    <Link
                        href={rankingsUrl(tab.order)}
                        aria-current={by === tab.order ? 'page' : undefined}
                        class="rounded px-3 py-1.5 text-sm font-medium {by ===
                        tab.order
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:text-foreground'}"
                    >
                        {tab.label}
                    </Link>
                {/each}
            </div>
            <p class="text-sm text-muted-foreground">
                {by === 'pp'
                    ? 'How hard your best plays were and how well you hit them. Your best counts in full, each next one less.'
                    : 'Your best score on every ranked chart, added up.'}
            </p>
        </nav>
    {/if}

    {#if entries.length === 0}
        <div class="rounded-md border p-6 text-sm text-muted-foreground">
            No ranked players yet.
        </div>
    {:else}
        {#if own}
            <div class="flex flex-col gap-2">
                <h2 class="text-sm font-medium text-muted-foreground">
                    Your rank
                </h2>
                <div class="overflow-hidden rounded-xl border bg-card">
                    {@render row(own)}
                </div>
            </div>
        {/if}

        <div class="overflow-hidden rounded-xl border bg-card">
            <!-- Header row (hidden on mobile) -->
            <div
                class="hidden border-b bg-muted/40 px-4 py-3 text-xs font-medium text-muted-foreground sm:grid sm:grid-cols-[3.5rem_1fr_5.5rem_6rem_8rem_repeat(3,4rem)] sm:items-center sm:gap-3"
            >
                <span>#</span>
                <span>Player</span>
                <span class="text-right">Precision</span>
                <span class="text-right">Charts</span>
                <span class="text-right"
                    >{by === 'pp' ? 'pp' : 'Total Score'}</span
                >
                <span
                    class="flex items-center justify-end gap-1"
                    title="Dondaful"
                >
                    <Crown class="size-3.5 text-fuchsia-500" />
                </span>
                <span
                    class="flex items-center justify-end gap-1"
                    title="Full Combo"
                >
                    <Crown class="size-3.5 text-amber-500" />
                </span>
                <span class="flex items-center justify-end gap-1" title="Clear">
                    <Crown class="size-3.5 text-sky-500" />
                </span>
            </div>

            <div class="divide-y">
                {#each entries as entry (entry.user_id)}
                    {@render row(entry)}
                {/each}
            </div>
        </div>

        {#if pages.last > 1}
            <div class="flex items-center justify-between">
                <p class="text-sm text-muted-foreground">
                    {numberFormatter.format(pages.total)} players
                </p>
                <div class="flex items-center gap-2">
                    {#if pages.current > 1}
                        {@render pageLink(pages.current - 1, 'Previous')}
                    {/if}
                    <span class="px-3 text-sm text-muted-foreground">
                        {pages.current} / {pages.last}
                    </span>
                    {#if pages.current < pages.last}
                        {@render pageLink(pages.current + 1, 'Next')}
                    {/if}
                </div>
            </div>
        {/if}
    {/if}
</section>
