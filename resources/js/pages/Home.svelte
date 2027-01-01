<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { buttonVariants } from '@/components/ui/button';
    import { taikoRouteParam } from '@/lib/taiko-version';
    import { toUrl } from '@/lib/utils';
    import { rankings } from '@/routes';
    import { create as createPlay } from '@/routes/play';
    import { show as wikiShow } from '@/routes/wiki';

    let {
        waddamburoOnline = 0,
        widget = null,
    }: {
        waddamburoOnline?: number;
        widget?: { src: string; width: number; height: number } | null;
    } = $props();

    const taikoParam = taikoRouteParam();
</script>

<AppHead title="Home" />

<section
    class="mx-auto flex w-full max-w-7xl flex-col items-center justify-center gap-12 px-4 py-20 lg:flex-row lg:gap-20"
>
    <div class="flex flex-col items-center text-center">
        <h1 class="text-4xl font-bold tracking-tight sm:text-5xl">
            Welcome to TaikOnline
        </h1>
        <p class="mt-4 max-w-2xl text-balance text-muted-foreground">
            Online play, rankings, and community for the rhythm cabinet.
        </p>
        <p
            class="mt-3 inline-flex items-center gap-2 text-sm font-medium text-green-600 dark:text-green-400"
        >
            <span class="size-2 rounded-full bg-green-500"></span>
            {waddamburoOnline}
            {waddamburoOnline === 1 ? 'player' : 'players'} online in Waddamburo
        </p>

        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <Link
                href={toUrl(createPlay(taikoParam))}
                class={buttonVariants({ variant: 'default' })}
            >
                Play on cabinet
            </Link>
            <Link
                href={toUrl(rankings(taikoParam))}
                class={buttonVariants({ variant: 'outline' })}
            >
                Browse Rankings
            </Link>
            <Link
                href={toUrl(wikiShow(taikoParam))}
                class={buttonVariants({ variant: 'outline' })}
            >
                Waddamburo Wiki
            </Link>
        </div>
    </div>

    {#if widget}
        <iframe
            src={widget.src}
            title="Community"
            width={widget.width}
            height={widget.height}
            class="max-w-full shrink-0 rounded-lg"
            loading="lazy"
            referrerpolicy="strict-origin-when-cross-origin"
            sandbox="allow-popups allow-popups-to-escape-sandbox allow-same-origin allow-scripts"
        ></iframe>
    {/if}
</section>
