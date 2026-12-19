<script module lang="ts">
    import { taikoRouteParam as taikoRouteParamForLayout } from '@/lib/taiko-version';
    import { edit } from '@/routes/profile';

    export const layout = {
        breadcrumbs: [
            {
                title: 'Profile settings',
                href: edit(taikoRouteParamForLayout()),
            },
        ],
    };
</script>

<script lang="ts">
    import { Form, page } from '@inertiajs/svelte';
    import AvatarController from '@/actions/App/Http/Controllers/Settings/AvatarController';
    import CardController from '@/actions/App/Http/Controllers/Settings/CardController';
    import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
    import AppHead from '@/components/AppHead.svelte';
    import DeleteUser from '@/components/DeleteUser.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import TextLink from '@/components/TextLink.svelte';
    import {
        Avatar,
        AvatarFallback,
        AvatarImage,
    } from '@/components/ui/avatar';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { getInitials } from '@/lib/initials';
    import { taikoRouteParam } from '@/lib/taiko-version';
    import { send } from '@/routes/verification';

    let {
        mustVerifyEmail,
        status = '',
        accessCode = null,
        accessCodeQr = null,
        hasOtherCard = false,
    }: {
        mustVerifyEmail: boolean;
        status?: string;
        accessCode?: string | null;
        accessCodeQr?: string | null;
        hasOtherCard?: boolean;
    } = $props();

    const user = $derived(page.props.auth.user);
</script>

<AppHead title="Profile settings" />

<h1 class="sr-only">Profile settings</h1>

<div class="flex flex-col space-y-6">
    <Heading
        variant="small"
        title="Profile information"
        description="Update your name, username, and email address"
    />

    <Form
        {...ProfileController.update.form(taikoRouteParam())}
        class="space-y-6"
        options={{ preserveScroll: true }}
    >
        {#snippet children({ errors, processing })}
            <div class="grid gap-2">
                <Label for="name">Name</Label>
                <Input
                    id="name"
                    name="name"
                    class="mt-1 block w-full"
                    value={user.name}
                    required
                    autocomplete="name"
                    placeholder="Display name"
                />
                <p class="text-sm text-muted-foreground">
                    This is your public display name and can be changed at any
                    time. It is also your name on Waddamburo's name board, so it
                    must fit there: about 10 letters or 7 Japanese characters.
                </p>
                <InputError class="mt-2" message={errors.name} />
            </div>

            <div class="grid gap-2">
                <Label for="username">Username</Label>
                <Input
                    id="username"
                    class="mt-1 block w-full"
                    value={user.username}
                    disabled
                    readonly
                    tabindex={-1}
                    aria-readonly="true"
                />
                <p class="text-sm text-muted-foreground">
                    Used to log in. Your username is permanent and cannot be
                    changed.
                </p>
            </div>

            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    class="mt-1 block w-full"
                    value={user.email}
                    required
                    autocomplete="username"
                    placeholder="Email address"
                />
                <InputError class="mt-2" message={errors.email} />
            </div>

            {#if mustVerifyEmail && !user.email_verified_at}
                <div>
                    <p class="-mt-4 text-sm text-muted-foreground">
                        Your email address is unverified.
                        <TextLink href={send()} as="button">
                            Click here to resend the verification email.
                        </TextLink>
                    </p>

                    {#if status === 'verification-link-sent'}
                        <div class="mt-2 text-sm font-medium text-green-600">
                            A new verification link has been sent to your email
                            address.
                        </div>
                    {/if}
                </div>
            {/if}

            <div class="flex items-center gap-4">
                <Button
                    type="submit"
                    disabled={processing}
                    data-test="update-profile-button">Save</Button
                >
            </div>
        {/snippet}
    </Form>
</div>

<div class="flex flex-col space-y-6">
    <Heading
        variant="small"
        title="Profile picture"
        description="Shown beside your name across TaikOnline. Square pictures fit best; others are cropped to their centre."
    />

    <div class="flex flex-wrap items-center gap-4">
        <Avatar class="size-20 overflow-hidden rounded-lg">
            {#if user.avatar}
                <AvatarImage
                    src={user.avatar}
                    alt={user.name}
                    class="bg-muted object-cover"
                />
            {:else}
                <AvatarFallback class="rounded-lg text-lg"
                    >{getInitials(user.name)}</AvatarFallback
                >
            {/if}
        </Avatar>

        <Form
            {...AvatarController.update.form(taikoRouteParam())}
            class="grid gap-2"
            options={{ preserveScroll: true }}
            resetOnSuccess
        >
            {#snippet children({ errors, processing })}
                <div class="flex flex-wrap items-center gap-2">
                    <Input
                        id="avatar"
                        name="image"
                        type="file"
                        accept="image/png,image/jpeg,image/webp"
                        class="max-w-xs"
                        required
                        aria-label="Picture to upload"
                    />
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={processing}
                        data-test="upload-avatar-button">Upload</Button
                    >
                </div>
                <p class="text-xs text-muted-foreground">
                    PNG, JPEG or WebP, up to 4 MB.
                </p>
                <InputError message={errors.image} />
            {/snippet}
        </Form>

        {#if user.avatar}
            <Form
                {...AvatarController.destroy.form(taikoRouteParam())}
                options={{ preserveScroll: true }}
            >
                {#snippet children({ processing })}
                    <Button
                        type="submit"
                        variant="ghost"
                        disabled={processing}
                        data-test="remove-avatar-button">Remove</Button
                    >
                {/snippet}
            </Form>
        {/if}
    </div>
</div>

<div class="flex flex-col space-y-6">
    <Heading
        variant="small"
        title="Banapassport access code"
        description="Your permanent access code for playing and viewing arcade scores online."
    />

    {#if accessCode}
        <div class="space-y-4">
            <div class="grid gap-2">
                <Label>Linked access code</Label>
                <Input value={accessCode} readonly class="mt-1 block w-full" />
            </div>

            {#if accessCodeQr}
                <div class="flex flex-col items-center gap-2">
                    <div class="rounded-md bg-white p-3">
                        <div class="h-[220px] w-[220px]">
                            <!-- eslint-disable-next-line svelte/no-at-html-tags -->
                            {@html accessCodeQr}
                        </div>
                    </div>
                    <p class="text-sm text-muted-foreground">
                        Scan with Zucchini's QR card reader to use this code in
                        place of a physical card.
                    </p>
                </div>
            {/if}
        </div>
    {/if}
</div>

<div class="flex flex-col space-y-6">
    <Heading
        variant="small"
        title="Cards"
        description="Your account has two cards at most: one for the original game's cabinets and one other. A new card replaces the one of its kind."
    />

    <ul class="space-y-1 text-sm">
        <li>
            <span class="font-medium">Original game:</span>
            {accessCode ? 'the access code above' : 'none'}. An old (MIFARE)
            Banapassport's code: the only kind the original game's cabinets
            take.
        </li>
        <li>
            <span class="font-medium">Other card:</span>
            {hasOtherCard ? 'linked' : 'none'}. A newer Banapassport, Suica or
            another IC card, a phone or watch: Waddamburo cabinets only.
        </li>
    </ul>

    <Form
        {...CardController.store.form(taikoRouteParam())}
        options={{ preserveScroll: true }}
        resetOnSuccess
        class="space-y-3"
    >
        {#snippet children({ errors, processing })}
            <div class="grid gap-2">
                <Label for="card-code">Cabinet code or access code</Label>
                <Input
                    id="card-code"
                    name="code"
                    inputmode="numeric"
                    autocomplete="off"
                    placeholder="Cabinet code or access code"
                />
                <p class="text-sm text-muted-foreground">
                    Enter the 6-digit code a Waddamburo cabinet shows, then tap
                    your card on its reader. Or type the 20-digit access code
                    printed on the back of a Banapassport.
                </p>
                <InputError message={errors.code} />
            </div>
            <Button type="submit" disabled={processing}>Link</Button>
        {/snippet}
    </Form>
</div>

<DeleteUser />
