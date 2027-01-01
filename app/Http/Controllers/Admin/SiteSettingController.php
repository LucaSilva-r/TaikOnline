<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Support\WidgetEmbed;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The website's own settings: where Community leads and the home page's widget. */
class SiteSettingController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('admin/Site', [
            'communityUrl' => SiteSetting::read(SiteSetting::COMMUNITY_URL),
            'homeWidget' => SiteSetting::read(SiteSetting::HOME_WIDGET),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'community_url' => ['nullable', 'url:https', 'max:2000'],
            'home_widget' => ['nullable', 'string', 'max:5000', function (string $attribute, mixed $value, Closure $fail): void {
                if (WidgetEmbed::parse($value) === null) {
                    $fail('Paste the widget\'s iframe, or its https address on another site.');
                }
            }],
        ]);
        SiteSetting::write(SiteSetting::COMMUNITY_URL, $validated['community_url'] ?? null);
        SiteSetting::write(SiteSetting::HOME_WIDGET, $validated['home_widget'] ?? null);

        return back();
    }
}
