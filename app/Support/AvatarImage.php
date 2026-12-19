<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Storage;

/** A user's profile picture (Waddamburo's Don-chan one, or an upload): a PNG, re-encoded and stored where User::avatar points. */
class AvatarImage
{
    /** Max output dimension for the stored avatar PNG. */
    public const MAX_SIZE = 512;

    /**
     * Stores a base64 PNG data URL as the user's avatar; false when it is no image. Re-decoded with GD so any
     * non-image payload smuggled into the data URL is dropped: only real raster pixels survive.
     */
    public static function store(User $user, string $dataUrl): bool
    {
        $raw = base64_decode(substr($dataUrl, strlen('data:image/png;base64,')), true);

        return $raw !== false && self::storeBytes($user, $raw);
    }

    /**
     * Stores an uploaded picture (PNG, JPEG or WebP bytes) as the user's avatar, cropped to its centre square
     * (avatars show square or round); false when it is no image.
     */
    public static function storeUpload(User $user, string $raw): bool
    {
        return self::storeBytes($user, $raw, square: true);
    }

    private static function storeBytes(User $user, string $raw, bool $square = false): bool
    {
        $source = @imagecreatefromstring($raw);
        if ($source === false) {
            return false;
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        [$fromX, $fromY, $width, $height] = $square
            ? [intdiv($width - $side, 2), intdiv($height - $side, 2), $side, $side]
            : [0, 0, $width, $height];
        $scale = min(1.0, self::MAX_SIZE / max($width, $height));
        $targetW = max(1, (int) round($width * $scale));
        $targetH = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($targetW, $targetH);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $source, 0, 0, $fromX, $fromY, $targetW, $targetH, $width, $height);

        ob_start();
        imagepng($canvas);
        Storage::disk('public')->put("avatars/{$user->id}.png", (string) ob_get_clean());

        return true;
    }
}
