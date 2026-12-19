<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\AvatarImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

/** The profile picture: an uploaded image (Waddamburo players can also make a Don-chan one in the game). */
class AvatarController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $input = $request->validate(['image' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096']]);
        $user = $request->user();

        if (! AvatarImage::storeUpload($user, (string) file_get_contents($input['image']->getRealPath()))) {
            return back()->withErrors(['image' => __('That file is not an image we can read.')]);
        }
        $user->forceFill(['avatar_updated_at' => now()])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile picture updated.')]);

        return back();
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        Storage::disk('public')->delete("avatars/{$user->id}.png");
        $user->forceFill(['avatar_updated_at' => null])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile picture removed.')]);

        return back();
    }
}
