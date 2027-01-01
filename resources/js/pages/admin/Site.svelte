<script module lang="ts">
    import { taikoRouteParam as indexTaikoRouteParam } from '@/lib/taiko-version';
    import siteIndexRoutes from '@/routes/admin/site';
    export const layout = {
        breadcrumbs: [
            {
                title: 'Site',
                href: siteIndexRoutes.edit(indexTaikoRouteParam()),
            },
        ],
    };
</script>

<script lang="ts">
    import { Form } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { taikoRouteParam } from '@/lib/taiko-version';
    import siteRoutes from '@/routes/admin/site';

    let {
        communityUrl,
        homeWidget,
    }: { communityUrl: string | null; homeWidget: string | null } = $props();
</script>

<AppHead title="Site" />

<div class="flex flex-1 flex-col gap-6 p-4">
    <div>
        <h1 class="text-xl font-semibold">Site</h1>
        <p class="text-sm text-muted-foreground">
            Both are optional: leave one empty to go without it.
        </p>
    </div>

    <Form
        {...siteRoutes.update.form(taikoRouteParam())}
        class="flex max-w-2xl flex-col gap-4 rounded-md border p-4"
        options={{ preserveScroll: true }}
    >
        {#snippet children({ errors, processing, recentlySuccessful })}
            <div class="flex flex-col gap-1.5">
                <Label for="site-community-url">Community link</Label>
                <Input
                    id="site-community-url"
                    name="community_url"
                    type="url"
                    value={communityUrl ?? ''}
                    placeholder="https://discord.gg/..."
                />
                <p class="text-sm text-muted-foreground">
                    Where Community in the top bar leads: Discord, Fluxer, a
                    forum.
                </p>
                <InputError message={errors.community_url} />
            </div>
            <div class="flex flex-col gap-1.5">
                <Label for="site-home-widget">Home page widget</Label>
                <textarea
                    id="site-home-widget"
                    name="home_widget"
                    rows="5"
                    maxlength="5000"
                    class="rounded-md border bg-background px-3 py-2 font-mono text-sm"
                    placeholder="<iframe src=&quot;https://discord.com/widget?id=...&quot; width=&quot;350&quot; height=&quot;500&quot;></iframe>"
                    value={homeWidget ?? ''}
                ></textarea>
                <p class="text-sm text-muted-foreground">
                    The iframe a service gives for its widget, or just its
                    address. Only the address and the size are used.
                </p>
                <InputError message={errors.home_widget} />
            </div>
            <div class="flex items-center gap-3">
                <Button type="submit" disabled={processing}>Save</Button>
                {#if recentlySuccessful}
                    <span class="text-sm text-muted-foreground">Saved.</span>
                {/if}
            </div>
        {/snippet}
    </Form>
</div>
