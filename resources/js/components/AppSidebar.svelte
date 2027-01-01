<script lang="ts">
    import { Link, page } from '@inertiajs/svelte';
    import Activity from 'lucide-svelte/icons/activity';
    import Bell from 'lucide-svelte/icons/bell';
    import Gamepad2 from 'lucide-svelte/icons/gamepad-2';
    import BookOpen from 'lucide-svelte/icons/book-open';
    import Globe from 'lucide-svelte/icons/globe';
    import Home from 'lucide-svelte/icons/home';
    import Disc from 'lucide-svelte/icons/disc';
    import LayoutGrid from 'lucide-svelte/icons/layout-grid';
    import Flag from 'lucide-svelte/icons/flag';
    import Gavel from 'lucide-svelte/icons/gavel';
    import Server from 'lucide-svelte/icons/server';
    import ShieldCheck from 'lucide-svelte/icons/shield-check';
    import TriangleAlert from 'lucide-svelte/icons/triangle-alert';
    import Users from 'lucide-svelte/icons/users';
    import Trophy from 'lucide-svelte/icons/trophy';
    import type { Snippet } from 'svelte';
    import AppLogo from '@/components/AppLogo.svelte';
    import NavFooter from '@/components/NavFooter.svelte';
    import NavMain from '@/components/NavMain.svelte';
    import NavUser from '@/components/NavUser.svelte';
    import {
        Sidebar,
        SidebarContent,
        SidebarFooter,
        SidebarHeader,
        SidebarMenu,
        SidebarMenuButton,
        SidebarMenuItem,
    } from '@/components/ui/sidebar';
    import { toUrl } from '@/lib/utils';
    import { taikoRouteParam } from '@/lib/taiko-version';
    import adminRoute from '@/routes/admin';
    import adminDanDojo from '@/routes/admin/dan-dojo';
    import adminBaids from '@/routes/admin/baids';
    import adminPlayers from '@/routes/admin/players';
    import adminSongs from '@/routes/admin/songs';
    import adminWaddamburoCharts from '@/routes/admin/waddamburo-charts';
    import adminSite from '@/routes/admin/site';
    import adminWaddamburoCabinets from '@/routes/admin/waddamburo-cabinets';
    import adminWaddamburoDan from '@/routes/admin/waddamburo-dan';
    import adminWaddamburoCommunity from '@/routes/admin/waddamburo-community';
    import adminWaddamburoNotices from '@/routes/admin/waddamburo-notices';
    import moderation from '@/routes/mod';
    import moderationReports from '@/routes/mod/reports';
    import moderationUploadWarnings from '@/routes/mod/upload-warnings';
    const { dashboard, recentPlays, status } = adminRoute;
    import { home } from '@/routes';
    import type { NavItem } from '@/types';

    let {
        children,
    }: {
        children?: Snippet;
    } = $props();

    const taikoParam = taikoRouteParam();

    const isAdmin = $derived(page.props.auth.user.role === 'admin');
    const moderationNavItems: NavItem[] = [
        {
            title: 'Moderation',
            href: moderation.index(taikoParam),
            icon: Gavel,
        },
        {
            title: 'Reports',
            href: moderationReports.index(taikoParam),
            icon: Flag,
        },
        {
            title: 'Upload warnings',
            href: moderationUploadWarnings.index(taikoParam),
            icon: TriangleAlert,
        },
    ];

    const adminNavItems: NavItem[] = [
        { title: 'Dashboard', href: dashboard(taikoParam), icon: LayoutGrid },
        { title: 'BAIDs', href: adminBaids.index(taikoParam), icon: Users },
        {
            title: 'Recent Plays',
            href: recentPlays(taikoParam),
            icon: Activity,
        },
        { title: 'Songs', href: adminSongs.index(taikoParam), icon: Disc },
        {
            title: 'Waddamburo Charts',
            href: adminWaddamburoCharts.index(taikoParam),
            icon: Trophy,
        },
        {
            title: 'Site',
            href: adminSite.edit(taikoParam),
            icon: Globe,
        },
        {
            title: 'Waddamburo Notices',
            href: adminWaddamburoNotices.index(taikoParam),
            icon: Bell,
        },
        {
            title: 'Waddamburo Cabinets',
            href: adminWaddamburoCabinets.index(taikoParam),
            icon: Gamepad2,
        },
        {
            title: 'Waddamburo Dan',
            href: adminWaddamburoDan.index(taikoParam),
            icon: BookOpen,
        },
        {
            title: 'Community songs',
            href: adminWaddamburoCommunity.index(taikoParam),
            icon: Disc,
        },
        {
            title: 'Dan Dojo',
            href: adminDanDojo.index(taikoParam),
            icon: BookOpen,
        },
        { title: 'Server Status', href: status(taikoParam), icon: Server },
        {
            title: 'Players',
            href: adminPlayers.index(taikoParam),
            icon: ShieldCheck,
        },
        ...moderationNavItems,
    ];
    // Moderators reach the moderation pages only.
    const mainNavItems = $derived(isAdmin ? adminNavItems : moderationNavItems);

    const footerNavItems: NavItem[] = [
        {
            title: 'Back to site',
            href: home({ taikoVersion: 'waddamburo' }),
            icon: Home,
        },
    ];
</script>

<Sidebar collapsible="icon" variant="inset">
    <SidebarHeader>
        <SidebarMenu>
            <SidebarMenuItem>
                <SidebarMenuButton size="lg" asChild>
                    {#snippet children(props)}
                        <Link
                            {...props}
                            href={toUrl(
                                isAdmin
                                    ? dashboard(taikoParam)
                                    : moderation.index(taikoParam),
                            )}
                            class={props.class}
                        >
                            <AppLogo />
                        </Link>
                    {/snippet}
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarHeader>

    <SidebarContent>
        <NavMain items={mainNavItems} />
    </SidebarContent>

    <SidebarFooter>
        <NavFooter external={false} items={footerNavItems} />
        <NavUser />
    </SidebarFooter>
</Sidebar>
{@render children?.()}
