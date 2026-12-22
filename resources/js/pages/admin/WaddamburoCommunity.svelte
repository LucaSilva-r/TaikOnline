<script module lang="ts">
    import { taikoRouteParam as indexTaikoRouteParam } from '@/lib/taiko-version';
    import waddamburoCommunityIndexRoutes from '@/routes/admin/waddamburo-community';
    export const layout = {
        breadcrumbs: [
            {
                title: 'Community songs',
                href: waddamburoCommunityIndexRoutes.index(
                    indexTaikoRouteParam(),
                ),
            },
        ],
    };
</script>

<script lang="ts">
    import { Form, router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { Badge } from '@/components/ui/badge';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { taikoRouteParam } from '@/lib/taiko-version';
    import waddamburoCommunityRoutes from '@/routes/admin/waddamburo-community';

    type Course = {
        course: number;
        notes: number | null;
        refused: number | null;
        official: number[];
    };
    type Song = {
        id: number;
        path: string | null;
        title: string | null;
        title_en: string | null;
        song_key: string | null;
        song_title: string | null;
        by_hand: boolean;
        removed: boolean;
        courses: Course[];
    };
    type Page = {
        data: Song[];
        total: number;
        current_page: number;
        last_page: number;
    };
    type Show = 'unlinked' | 'differs' | 'removed' | 'all';

    let {
        songs,
        filters,
    }: { songs: Page; filters: { q: string; show: Show } } = $props();

    const COURSES = ['Easy', 'Normal', 'Hard', 'Oni', 'Ura'];
    const SHOW: Record<Show, string> = {
        unlinked: 'Not linked to a game song',
        differs: 'Left out: other note counts than the game',
        removed: 'Removed from community',
        all: 'All songs',
    };

    function visit(changes: { q?: string; show?: Show; page?: number }): void {
        router.get(
            waddamburoCommunityRoutes.index(taikoRouteParam()).url,
            { q: filters.q, show: filters.show, ...changes },
            { preserveState: true },
        );
    }
</script>

<AppHead title="Community songs" />

<div class="flex flex-1 flex-col gap-4 p-4">
    <div>
        <h1 class="text-xl font-semibold">Community songs</h1>
        <p class="text-sm text-muted-foreground">
            The community repository's songs, synced daily and ranked. A linked
            song shares the game song's page and counts in its dan courses where
            the notes match; the others have a page of their own. Links are made
            by title and note counts; one made here stays. Charts without the
            game's note count are left out (in red; an older right one ranks if
            there is).
        </p>
    </div>

    <form
        class="flex flex-wrap gap-2"
        onsubmit={(event) => {
            event.preventDefault();
            visit({
                q: String(new FormData(event.currentTarget).get('q') ?? ''),
            });
        }}
    >
        <Input
            name="q"
            value={filters.q}
            placeholder="Title, path or song id"
            class="max-w-sm"
        />
        <select
            class="h-9 rounded-md border bg-background px-3 text-sm"
            value={filters.show}
            onchange={(event) =>
                visit({ show: event.currentTarget.value as Show })}
        >
            {#each Object.entries(SHOW) as [value, label] (value)}
                <option {value}>{label}</option>
            {/each}
        </select>
        <Button type="submit" variant="secondary">Search</Button>
    </form>

    <div class="overflow-x-auto rounded-md border">
        <table class="w-full min-w-[56rem] text-sm">
            <thead class="bg-muted/50 text-left">
                <tr>
                    <th class="px-3 py-2 font-medium">Song</th>
                    <th class="px-3 py-2 font-medium">Notes (game)</th>
                    <th class="px-3 py-2 font-medium">Game song</th>
                </tr>
            </thead>
            <tbody>
                {#each songs.data as song (song.id)}
                    <tr class="border-t align-top">
                        <td class="px-3 py-2">
                            <div class="flex items-center gap-2 font-medium">
                                {song.title ?? 'Untitled'}
                                {#if song.removed}<Badge variant="outline"
                                        >Removed</Badge
                                    >{/if}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {song.path ?? 'Its file was replaced'}
                            </div>
                        </td>
                        <td class="px-3 py-2 tabular-nums">
                            {#each song.courses as course (course.course)}
                                <div
                                    class={course.refused !== null
                                        ? 'text-destructive'
                                        : 'text-muted-foreground'}
                                >
                                    {COURSES[course.course]}
                                    {course.refused ?? course.notes ?? '?'}
                                    {#if course.official.length > 0}({course.official.join(
                                            ', ',
                                        )}){/if}
                                </div>
                            {/each}
                        </td>
                        <td class="px-3 py-2">
                            <Form
                                {...waddamburoCommunityRoutes.update.form({
                                    ...taikoRouteParam(),
                                    song: song.id,
                                })}
                                options={{ preserveScroll: true }}
                            >
                                {#snippet children({ processing, errors })}
                                    <div class="flex items-center gap-2">
                                        <Input
                                            name="song_key"
                                            value={song.song_key ?? ''}
                                            placeholder="Game song id"
                                            aria-label="Game song id"
                                            class="h-8 w-44"
                                        />
                                        <Button
                                            type="submit"
                                            size="sm"
                                            variant="outline"
                                            disabled={processing}>Link</Button
                                        >
                                        {#if song.by_hand}
                                            <Button
                                                type="submit"
                                                name="automatic"
                                                value="1"
                                                size="sm"
                                                variant="ghost"
                                                disabled={processing}
                                                title="Match it again at the next sync"
                                                >Automatic</Button
                                            >
                                        {/if}
                                    </div>
                                    {#if errors.song_key}<p
                                            class="mt-1 text-xs text-destructive"
                                        >
                                            {errors.song_key}
                                        </p>{/if}
                                {/snippet}
                            </Form>
                            {#if song.song_title}<div
                                    class="mt-1 text-xs text-muted-foreground"
                                >
                                    {song.song_title}
                                </div>{/if}
                        </td>
                    </tr>
                {:else}
                    <tr
                        ><td
                            colspan="3"
                            class="px-3 py-6 text-center text-muted-foreground"
                            >No songs here.</td
                        ></tr
                    >
                {/each}
            </tbody>
        </table>
    </div>

    <div class="flex items-center gap-2 text-sm text-muted-foreground">
        <Button
            size="sm"
            variant="outline"
            disabled={songs.current_page <= 1}
            onclick={() => visit({ page: songs.current_page - 1 })}
            >Previous</Button
        >
        <Button
            size="sm"
            variant="outline"
            disabled={songs.current_page >= songs.last_page}
            onclick={() => visit({ page: songs.current_page + 1 })}>Next</Button
        >
        Page {songs.current_page} of {songs.last_page} · {songs.total} songs
    </div>
</div>
