<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** What the operator sets for the website itself (Admin > Site). A setting left empty has no row. */
#[Fillable(['key', 'value'])]
class SiteSetting extends Model
{
    /** Where "Community" in the top bar leads, in place of the site's own page. */
    public const COMMUNITY_URL = 'community_url';

    /** The home page's widget, as pasted: an iframe snippet, or an https address. */
    public const HOME_WIDGET = 'home_widget';

    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public static function read(string $key): ?string
    {
        return self::query()->whereKey($key)->value('value');
    }

    public static function write(string $key, ?string $value): void
    {
        if (blank($value)) {
            self::query()->whereKey($key)->delete();
        } else {
            self::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }
    }
}
