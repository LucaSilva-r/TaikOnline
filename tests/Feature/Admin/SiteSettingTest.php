<?php

use App\Models\SiteSetting;
use App\Models\User;
use App\Support\WidgetEmbed;
use Inertia\Testing\AssertableInertia as Assert;

it('shows the admin\'s widget on the home page and sends Community to their link', function (): void {
    $this->get('/waddamburo')->assertInertia(fn (Assert $page) => $page->component('Home')->where('widget', null));
    $this->get('/waddamburo/community')->assertInertia(fn (Assert $page) => $page->component('Community'));

    $admin = User::factory()->withTwoFactor()->create(['role' => 'admin']);
    $snippet = '<iframe src="https://discord.com/widget?id=1&theme=dark" width="350" height="500" onload="alert(1)"></iframe><script>alert(1)</script>';
    $this->actingAs($admin)->put('/waddamburo/admin/site', ['community_url' => 'https://discord.gg/x', 'home_widget' => $snippet])
        ->assertSessionHasNoErrors()->assertRedirect();
    $this->get('/waddamburo/admin/site')->assertInertia(fn (Assert $page) => $page->component('admin/Site')
        ->where('communityUrl', 'https://discord.gg/x')->where('homeWidget', $snippet));
    $this->get('/waddamburo')->assertInertia(fn (Assert $page) => $page
        ->where('widget', ['src' => 'https://discord.com/widget?id=1&theme=dark', 'width' => 350, 'height' => 500]));
    $this->get('/waddamburo/community')->assertRedirect('https://discord.gg/x');

    $this->put('/waddamburo/admin/site', ['community_url' => '', 'home_widget' => ''])->assertSessionHasNoErrors();
    expect(SiteSetting::query()->count())->toBe(0);
});

it('refuses links and widgets that are not another site\'s https address', function (string $field, string $value): void {
    $this->actingAs(User::factory()->withTwoFactor()->create(['role' => 'admin']))
        ->put('/waddamburo/admin/site', [$field => $value])->assertSessionHasErrors($field);
})->with([
    ['community_url', 'javascript:alert(1)'],
    ['home_widget', 'javascript:alert(1)'],
    ['home_widget', '<iframe src="javascript:alert(1)"></iframe>'],
    ['home_widget', '<iframe src="http://example.com"></iframe>'],
    ['home_widget', '<iframe srcdoc="<script>alert(1)</script>"></iframe>'],
    ['home_widget', '<script src="https://example.com/x.js"></script>'],
]);

it('takes a bare address, and sizes within reason', function (): void {
    expect(WidgetEmbed::parse('https://example.com/widget'))->toBe(['src' => 'https://example.com/widget', 'width' => 350, 'height' => 500])
        ->and(WidgetEmbed::parse('<iframe src="https://example.com" width="100%" height="99999"></iframe>'))
        ->toBe(['src' => 'https://example.com', 'width' => 350, 'height' => 1000])
        // (this site's own pages would not be held by the sandbox)
        ->and(WidgetEmbed::parse('https://'.request()->getHost().'/waddamburo'))->toBeNull();
});

it('keeps the site settings to admins', function (): void {
    $this->actingAs(User::factory()->create())->put('/waddamburo/admin/site', ['community_url' => 'https://discord.gg/x']);
    expect(SiteSetting::query()->count())->toBe(0);
});
