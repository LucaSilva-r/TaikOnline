<script lang="ts">
    import { Deferred, Form, Link, router } from '@inertiajs/svelte';
    import ArrowLeft from 'lucide-svelte/icons/arrow-left';
    import Crown from 'lucide-svelte/icons/crown';
    import ExternalLink from 'lucide-svelte/icons/external-link';
    import Flag from 'lucide-svelte/icons/flag';
    import Gavel from 'lucide-svelte/icons/gavel';
    import AnalysisPanel from '@/components/AnalysisPanel.svelte';
    import AppHead from '@/components/AppHead.svelte';
    import DanRankTag from '@/components/DanRankTag.svelte';
    import InputError from '@/components/InputError.svelte';
    import PlayInspection from '@/components/PlayInspection.svelte';
    import type { Inspection } from '@/components/PlayInspection.svelte';
    import ReplayPlayer from '@/components/ReplayPlayer.svelte';
    import type { Replay } from '@/components/ReplayPlayer.svelte';
    import {
        Avatar,
        AvatarFallback,
        AvatarImage,
    } from '@/components/ui/avatar';
    import { Badge } from '@/components/ui/badge';
    import { Button, buttonVariants } from '@/components/ui/button';
    import { Skeleton } from '@/components/ui/skeleton';
    import { getInitials } from '@/lib/initials';
    import { taikoRouteParam } from '@/lib/taiko-version';
    import { toUrl } from '@/lib/utils';
    import { show as boardShow } from '@/routes/board';
    import moderationPlayers from '@/routes/mod/players';
    import moderationPlays from '@/routes/mod/plays';
    import { report as reportPlay, show as playsShow } from '@/routes/plays';
    import songs from '@/routes/songs';

    type Play = {
        id: string;
        score: number;
        /** Null on charts that are not ranked, and until scored. */
        pp: number | null;
        /** The most the chart can give (null until rated). */
        pp_max: number | null;
        great: number;
        good: number;
        miss: number;
        max_combo: number;
        rolls: number;
        roll_max: number | null;
        gauge: number;
        cleared: boolean;
        crown: number;
        precision: number;
        level: number;
        options: string[];
        played_at: string | null;
        audio_offset_ms: number | null;
        input_offset_ms: number | null;
        scored: boolean;
        placement: number | null;
    };
    type BattleCounts = {
        great: number;
        good: number;
        miss: number;
        rolls: number;
    };
    type AiBattle = {
        verified: boolean;
        counted: boolean;
        won: boolean | null;
        sections: string;
        counts: { player: BattleCounts; ai: BattleCounts }[];
        points: number;
        support_level: number | null;
        progress: {
            rank: number;
            points: number;
            wins: number;
            points_to_next: number;
        };
    };
    type Stats = {
        mean_offset: number | null;
        early: number;
        late: number;
        roll_speed: { average: number; peak: number } | null;
    } | null;
    type OtherPlay = {
        id: string;
        score: number;
        crown: number;
        options: string[];
        played_at: string | null;
        hidden: boolean;
    };
    type Moderation = {
        baid: number;
        hidden_at: string | null;
        hidden_reason: string | null;
        sanctions: string[];
        can_act: boolean;
        open_reports: number;
        analysis_flag: string | null;
        analysis: Record<string, unknown> | null;
    };

    let {
        play,
        player,
        chart,
        otherPlays,
        aiBattle,
        stats,
        replay,
        report,
        moderation,
        inspection,
    }: {
        play: Play;
        player: { user_id: number | null; name: string; avatar: string | null };
        chart: {
            song_id: number | null;
            title: string;
            title_en: string | null;
            difficulty: string | null;
            ranked: boolean;
            external_url: string | null;
        };
        otherPlays: OtherPlay[];
        aiBattle: AiBattle | null;
        stats?: Stats;
        replay?: Replay | null;
        report: {
            reasons: { value: string; label: string }[];
            reported: boolean;
        } | null;
        moderation: Moderation | null;
        inspection?: Inspection | null;
    } = $props();

    // The replay's playhead, shared with the staff charts (they follow it and seek it).
    let replayTime = $state(0);

    const taikoParam = taikoRouteParam();
    const numberFormatter = new Intl.NumberFormat('en-US');
    const dateFormatter = new Intl.DateTimeFormat('en-US', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
    const levels = ['Easy', 'Normal', 'Hard', 'Oni', 'Ura'];

    function formatDate(value: string | null): string {
        return value ? dateFormatter.format(new Date(value)) : '—';
    }

    function levelClass(level: number): string {
        return (
            {
                1: 'bg-rose-500 text-white',
                2: 'bg-sky-500 text-white',
                3: 'bg-emerald-500 text-white',
                4: 'bg-fuchsia-600 text-white',
                5: 'bg-violet-800 text-white',
            }[level] ?? 'bg-muted text-muted-foreground'
        );
    }

    function crownLabel(crown: number): string {
        return (
            { 1: 'Clear', 2: 'Full combo', 3: 'Dondaful' }[crown] ?? 'No crown'
        );
    }

    function crownClass(crown: number): string {
        return (
            {
                1: 'text-sky-500',
                2: 'text-amber-500',
                3: 'text-fuchsia-500',
            }[crown] ?? 'text-muted-foreground/30'
        );
    }

    function signed(value: number): string {
        return `${value > 0 ? '+' : ''}${value}`;
    }

    let reporting = $state(false);

    function dismissReports() {
        const reason = prompt(
            'Dismiss the open reports on this play? Reason (optional):',
        );

        if (reason !== null) {
            router.patch(
                moderationPlays.dismissReports({ ...taikoParam, play: play.id })
                    .url,
                { reason },
                { preserveScroll: true },
            );
        }
    }

    function hide() {
        const reason = prompt('Hide this play from every board. Reason:');

        if (reason) {
            router.patch(
                moderationPlays.hide({ ...taikoParam, play: play.id }).url,
                { reason },
                { preserveScroll: true },
            );
        }
    }

    function restore() {
        const reason = prompt('Restore this play? Reason (optional):');

        if (reason !== null) {
            router.patch(
                moderationPlays.restore({ ...taikoParam, play: play.id }).url,
                { reason },
                { preserveScroll: true },
            );
        }
    }
</script>

<AppHead title={`${player.name} · ${chart.title}`} />

<section class="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-8">
    {#if chart.song_id !== null}
        <Link
            href={toUrl(songs.show({ ...taikoParam, song: chart.song_id }))}
            class="inline-flex w-fit items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
        >
            <ArrowLeft class="size-4" />
            {chart.title}
        </Link>
    {/if}

    <!-- Header -->
    <div
        class="relative overflow-hidden rounded-xl border bg-gradient-to-br from-[var(--taiko-accent-soft)] via-card to-card px-6 py-7"
    >
        <div class="relative flex flex-col gap-5 sm:flex-row sm:items-center">
            <svelte:element
                this={player.user_id !== null ? 'a' : 'div'}
                href={player.user_id !== null
                    ? toUrl(boardShow({ ...taikoParam, user: player.user_id }))
                    : undefined}
                class="flex min-w-0 flex-1 items-center gap-4"
            >
                <Avatar class="size-16 border-2 border-background bg-muted">
                    {#if player.avatar}
                        <AvatarImage
                            src={player.avatar}
                            alt={player.name}
                            class="object-cover"
                        />
                    {:else}
                        <AvatarFallback class="font-semibold">
                            {getInitials(player.name)}
                        </AvatarFallback>
                    {/if}
                </Avatar>
                <div class="min-w-0">
                    <div class="flex min-w-0 items-center gap-2">
                        <DanRankTag userId={player.user_id} />
                        <span class="truncate text-xl font-bold tracking-tight"
                            >{player.name}</span
                        >
                    </div>
                    <div
                        class="mt-1 flex flex-wrap items-center gap-2 text-sm text-muted-foreground"
                    >
                        <span
                            class="rounded px-2 py-0.5 text-xs font-semibold {levelClass(
                                play.level,
                            )}"
                            >{chart.difficulty ??
                                levels[play.level - 1] ??
                                ''}</span
                        >
                        <span class="truncate">{chart.title}</span>
                        {#if !chart.ranked}
                            <Badge variant="secondary">Unranked</Badge>
                        {/if}
                    </div>
                    <div class="mt-1 text-xs text-muted-foreground">
                        {formatDate(play.played_at)}
                    </div>
                </div>
            </svelte:element>
            <div class="flex items-center gap-4 sm:text-right">
                <Crown
                    class="size-8 {crownClass(play.crown)}"
                    aria-label={crownLabel(play.crown)}
                />
                <div>
                    <div class="text-3xl font-bold tabular-nums">
                        {numberFormatter.format(play.score)}
                    </div>
                    <div class="text-sm text-muted-foreground">
                        {crownLabel(play.crown)} · {play.precision.toFixed(2)}%
                        {#if play.pp !== null}
                            · {Math.round(play.pp)}{play.pp_max
                                ? ` / ${Math.round(play.pp_max)}`
                                : ''} pp
                        {/if}
                        {#if play.placement !== null}
                            · #{play.placement} on this chart
                        {/if}
                    </div>
                </div>
            </div>
        </div>
        {#if play.options.length > 0 || chart.external_url}
            <div class="relative mt-4 flex flex-wrap items-center gap-2">
                {#each play.options as option (option)}
                    <Badge variant="outline">{option}</Badge>
                {/each}
                {#if chart.external_url}
                    <a
                        href={chart.external_url}
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1 text-xs font-medium text-[var(--taiko-accent-label)] hover:underline"
                    >
                        View on osu!
                        <ExternalLink class="size-3" />
                    </a>
                {/if}
            </div>
        {/if}
    </div>

    {#if report}
        {#if report.reported}
            <p class="flex items-center gap-2 text-sm text-muted-foreground">
                <Flag class="size-4" /> You reported this play. Thanks.
            </p>
        {:else if !reporting}
            <Button
                variant="ghost"
                size="sm"
                class="w-fit gap-2 text-muted-foreground"
                onclick={() => (reporting = true)}
            >
                <Flag class="size-4" /> Report this play
            </Button>
        {:else}
            <Form
                {...reportPlay.form({ ...taikoParam, id: play.id })}
                class="flex max-w-xl flex-col gap-3 rounded-lg border bg-card p-4"
                options={{ preserveScroll: true }}
                onSuccess={() => (reporting = false)}
            >
                {#snippet children({ errors, processing })}
                    <div class="font-medium">Report this play</div>
                    <select
                        name="reason"
                        class="h-9 rounded-md border bg-background px-2 text-sm"
                        aria-label="Reason"
                    >
                        {#each report.reasons as reason (reason.value)}
                            <option value={reason.value}>{reason.label}</option>
                        {/each}
                    </select>
                    <textarea
                        name="comment"
                        maxlength={500}
                        rows={2}
                        placeholder="What did you notice? (optional)"
                        class="rounded-md border bg-background px-2 py-1 text-sm"
                    ></textarea>
                    <InputError message={errors.reason ?? errors.comment} />
                    <div class="flex gap-2">
                        <Button type="submit" size="sm" disabled={processing}
                            >Send report</Button
                        >
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onclick={() => (reporting = false)}>Cancel</Button
                        >
                    </div>
                {/snippet}
            </Form>
        {/if}
    {/if}

    {#if !play.scored}
        <p class="text-sm text-muted-foreground">
            The server has not scored this play from its replay yet (its chart
            is not uploaded): these are the numbers the game sent.
        </p>
    {/if}

    {#if aiBattle}
        <section class="rounded-xl border bg-card p-6" aria-label="AI battle">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-semibold">AI battle</h2>
                <Badge variant={aiBattle.verified ? 'outline' : 'secondary'}>
                    {aiBattle.verified ? 'Verified' : 'Unverified'}
                </Badge>
            </div>
            {#if aiBattle.verified}
                <p class="mt-2 text-lg font-semibold">
                    {aiBattle.won ? 'Battle won' : 'Battle lost'}
                </p>
                <p class="mt-1 text-sm text-muted-foreground">
                    {#if aiBattle.counted}
                        +{aiBattle.points} rank points
                        {#if aiBattle.points === 0 && !play.cleared}
                            · A gauge clear is required for rank points.
                        {:else if aiBattle.support_level}
                            · Support charts earn wins, but no rank points.
                        {/if}
                    {:else}
                        This battle does not count toward online AI progress.
                    {/if}
                </p>
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="text-muted-foreground">
                            <tr
                                ><th class="py-2">Section</th><th>Result</th><th
                                    >You · Good / OK / Bad</th
                                ><th>AI · Good / OK / Bad</th></tr
                            >
                        </thead>
                        <tbody>
                            {#each aiBattle.sections.split('') as result, index (index)}
                                <tr class="border-t">
                                    <td class="py-2">{index + 1}</td>
                                    <td class="font-medium"
                                        >{result === 'W' ? 'Win' : 'Loss'}</td
                                    >
                                    <td class="tabular-nums"
                                        >{#if aiBattle.counts[index]}{aiBattle
                                                .counts[index].player.great} / {aiBattle
                                                .counts[index].player.good} / {aiBattle
                                                .counts[index].player
                                                .miss}{:else}—{/if}</td
                                    >
                                    <td class="tabular-nums"
                                        >{#if aiBattle.counts[index]}{aiBattle
                                                .counts[index].ai.great} / {aiBattle
                                                .counts[index].ai.good} / {aiBattle
                                                .counts[index].ai
                                                .miss}{:else}—{/if}</td
                                    >
                                </tr>
                            {/each}
                        </tbody>
                    </table>
                </div>
            {:else}
                <p class="mt-2 text-sm text-muted-foreground">
                    This battle has no verified AI result. Offline plays and
                    older clients do not earn online AI points or reward wins.
                </p>
            {/if}
            <p class="mt-4 border-t pt-4 text-sm">
                Current AI rank {aiBattle.progress.rank} · {numberFormatter.format(
                    aiBattle.progress.points,
                )} points · {numberFormatter.format(aiBattle.progress.wins)} battle
                wins
                {#if aiBattle.progress.rank >= 10}
                    · Higher ranks need challenge progression, which is not
                    available yet.
                {:else if aiBattle.progress.points_to_next > 0}
                    · {aiBattle.progress.points_to_next} points to the next rank
                {/if}
            </p>
        </section>
    {/if}

    <!-- Counts -->
    <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
        {#each [{ label: 'Good', value: play.great, class: 'text-orange-500' }, { label: 'Ok', value: play.good, class: '' }, { label: 'Bad', value: play.miss, class: 'text-sky-500' }, { label: 'Max combo', value: play.max_combo, class: '' }, { label: 'Drumroll', value: play.roll_max !== null ? `${play.rolls} / ${play.roll_max}` : play.rolls, class: '' }, { label: 'Soul gauge', value: `${play.gauge}${play.cleared ? ' · cleared' : ''}`, class: '' }] as stat (stat.label)}
            <div class="rounded-lg border bg-card p-4">
                <div class="text-sm text-muted-foreground">{stat.label}</div>
                <div
                    class="mt-1 text-2xl font-semibold tabular-nums {stat.class}"
                >
                    {typeof stat.value === 'number'
                        ? numberFormatter.format(stat.value)
                        : stat.value}
                </div>
            </div>
        {/each}
    </div>

    <!-- The play, as the engine judged it. For staff it stays at the top of the screen, so the lane and
         its time stay in view beside the charts below. -->
    <div
        class={moderation
            ? 'sticky top-0 z-40 -my-2 border-b bg-background/95 py-2 backdrop-blur supports-[backdrop-filter]:bg-background/80'
            : ''}
    >
        <Deferred data="replay">
            {#snippet fallback()}
                <Skeleton class="h-[190px] rounded-lg" />
            {/snippet}
            {#if replay}
                <ReplayPlayer {replay} bind:time={replayTime} />
            {/if}
        </Deferred>
    </div>

    <!-- From the engine's timeline -->
    <Deferred data="stats">
        {#snippet fallback()}
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                {#each [0, 1, 2, 3] as index (index)}
                    <Skeleton class="h-[86px] rounded-lg" />
                {/each}
            </div>
        {/snippet}
        {#if stats}
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div class="rounded-lg border bg-card p-4">
                    <div class="text-sm text-muted-foreground">
                        Average timing
                    </div>
                    <div class="mt-1 text-2xl font-semibold tabular-nums">
                        {stats.mean_offset === null
                            ? '—'
                            : `${signed(stats.mean_offset)} ms`}
                    </div>
                </div>
                <div class="rounded-lg border bg-card p-4">
                    <div class="text-sm text-muted-foreground">
                        Early / late hits
                    </div>
                    <div class="mt-1 text-2xl font-semibold tabular-nums">
                        {stats.early} / {stats.late}
                    </div>
                </div>
                <div class="rounded-lg border bg-card p-4">
                    <div class="text-sm text-muted-foreground">
                        Drumroll speed
                    </div>
                    <div class="mt-1 text-2xl font-semibold tabular-nums">
                        {stats.roll_speed
                            ? `${stats.roll_speed.average} hits/s`
                            : '—'}
                    </div>
                </div>
                <div class="rounded-lg border bg-card p-4">
                    <div class="text-sm text-muted-foreground">
                        Fastest drumroll
                    </div>
                    <div class="mt-1 text-2xl font-semibold tabular-nums">
                        {stats.roll_speed
                            ? `${stats.roll_speed.peak} hits/s`
                            : '—'}
                    </div>
                </div>
            </div>
        {/if}
    </Deferred>

    {#if moderation}
        <section
            class="flex flex-col gap-4 rounded-xl border border-amber-500/40 bg-amber-500/5 p-5"
        >
            <div class="flex flex-wrap items-center gap-2">
                <Gavel class="size-5 text-amber-600 dark:text-amber-400" />
                <h2 class="font-semibold">Moderation</h2>
                <span class="text-xs text-muted-foreground"
                    >Staff only. Never share what is here with players.</span
                >
                {#if moderation.hidden_at}
                    <Badge
                        variant="secondary"
                        class="border-0 bg-red-500/15 text-red-600 dark:text-red-400"
                        >hidden {formatDate(moderation.hidden_at)}</Badge
                    >
                {/if}
                {#if moderation.open_reports > 0}
                    <Badge
                        variant="secondary"
                        class="border-0 bg-red-500/15 text-red-600 dark:text-red-400"
                        >{moderation.open_reports} open report{moderation.open_reports ===
                        1
                            ? ''
                            : 's'}</Badge
                    >
                {/if}
                {#each moderation.sanctions as sanction (sanction)}
                    <Badge
                        variant="secondary"
                        class="border-0 bg-red-500/15 text-red-600 dark:text-red-400"
                        >{sanction}</Badge
                    >
                {/each}
                <div class="ml-auto flex flex-wrap gap-2">
                    <Link
                        href={toUrl(
                            moderationPlayers.show({
                                ...taikoParam,
                                player: moderation.baid,
                            }),
                        )}
                        class={buttonVariants({
                            variant: 'outline',
                            size: 'sm',
                        })}>Player · sanctions</Link
                    >
                    {#if moderation.can_act}
                        {#if moderation.open_reports > 0}
                            <Button
                                size="sm"
                                variant="outline"
                                onclick={dismissReports}>Dismiss reports</Button
                            >
                        {/if}
                        {#if moderation.hidden_at}
                            <Button
                                size="sm"
                                variant="outline"
                                onclick={restore}>Restore play</Button
                            >
                        {:else}
                            <Button
                                size="sm"
                                variant="destructive"
                                onclick={hide}>Hide play</Button
                            >
                        {/if}
                    {/if}
                </div>
            </div>
            {#if moderation.hidden_reason}
                <p class="text-sm text-muted-foreground">
                    Hidden because: {moderation.hidden_reason}
                </p>
            {/if}
            <AnalysisPanel
                flag={moderation.analysis_flag}
                analysis={moderation.analysis}
            />
            <Deferred data="inspection">
                {#snippet fallback()}
                    <Skeleton class="h-64 rounded-lg" />
                {/snippet}
                {#if inspection}
                    <PlayInspection
                        {inspection}
                        bind:time={
                            () => (replay ? replayTime : null),
                            (value) => {
                                if (value !== null) {
                                    replayTime = value;
                                }
                            }
                        }
                    />
                {:else}
                    <p class="text-sm text-muted-foreground">
                        No timeline yet: the play has not been rescored by a
                        Waddamburo that keeps it (app:rescore-waddamburo-plays
                        --all), or its chart is not uploaded.
                    </p>
                {/if}
            </Deferred>
        </section>
    {/if}

    {#if otherPlays.length > 0}
        <section class="overflow-hidden rounded-lg border bg-card">
            <h2 class="border-b px-5 py-3 font-semibold">
                {player.name}'s other plays on this chart
            </h2>
            <div class="divide-y">
                {#each otherPlays as other (other.id)}
                    <Link
                        href={toUrl(playsShow({ ...taikoParam, id: other.id }))}
                        class="flex items-center gap-3 px-5 py-3 transition-colors hover:bg-muted/50 {other.hidden
                            ? 'text-muted-foreground'
                            : ''}"
                    >
                        <Crown
                            class="size-4 shrink-0 {crownClass(other.crown)}"
                            aria-label={crownLabel(other.crown)}
                        />
                        <span class="font-semibold tabular-nums"
                            >{numberFormatter.format(other.score)}</span
                        >
                        {#each other.options as option (option)}
                            <Badge variant="outline">{option}</Badge>
                        {/each}
                        {#if other.hidden}
                            <Badge variant="secondary">hidden</Badge>
                        {/if}
                        <span class="ml-auto text-xs text-muted-foreground"
                            >{formatDate(other.played_at)}</span
                        >
                    </Link>
                {/each}
            </div>
        </section>
    {/if}
</section>
