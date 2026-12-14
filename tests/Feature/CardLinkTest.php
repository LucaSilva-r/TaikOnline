<?php

use App\Models\GameCard;
use App\Models\Player;
use App\Models\User;
use App\Models\WdbCabinet;
use App\Services\CabinetPairingCodeGenerator;
use App\Services\MifareAccessCodeService;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    Cache::flush();
    // Made-up NBGIC tables (identity permutation): MifareAccessCodeService::generate() makes Zucchini-usable codes.
    $records = [];
    for ($profile = 0; $profile < 8; $profile++) {
        $records[] = bin2hex(pack('N', 300 + $profile).'30'.$profile."\0".implode(array_map('chr', range(0, 55))).pack('J', 0));
    }
    config()->set('taiko_green.nbgic_profile_records', implode(',', $records));
    app()->instance(CabinetPairingCodeGenerator::class, new class extends CabinetPairingCodeGenerator
    {
        public function generate(): string
        {
            return '123456';
        }
    });
});

function cardLinkPoll(string $token, ?string $session = null, string $state = 'attract', string $links = '1'): array
{
    $payload = [];
    $body = test()->withHeader('Authorization', "Bearer {$token}")->post('/api/wdb/cabinet/pairing', array_filter([
        'cabinet_id' => '1234abcd',
        'state' => $state,
        'accepting' => '1',
        'links' => $links,
        'session' => $session,
    ]))->assertOk()->getContent();
    parse_str(str_replace("\n", '&', trim($body)), $payload);

    return $payload;
}

test('a cabinet code links the next card the cabinet reads', function (): void {
    [, $token] = WdbCabinet::issue('Cab', null);
    $user = User::factory()->create(['name' => 'Wada']);
    $player = Player::query()->create(['user_id' => $user->id]);
    GameCard::query()->create(['access_code' => '11111111111111111111', 'baid' => $player->baid]);

    $session = cardLinkPoll($token)['session'];
    $this->actingAs($user)->post('/waddamburo/settings/cards', ['code' => '123-456'])->assertRedirect()->assertSessionHasNoErrors();
    expect(cardLinkPoll($token, $session))->status->toBe('linking')->name->toBe('Wada');

    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/wdb/cards', ['access_code' => '00081234567890123456'])->assertOk();

    // The Suica replaced the other card (none had a Zucchini-usable code here): one card of each kind.
    expect($player->cards()->pluck('access_code')->all())->toBe(['00081234567890123456'])
        ->and(cardLinkPoll($token, $session)['status'])->toBe('complete');
    // The link was used: the next unknown card is refused again.
    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/wdb/cards', ['access_code' => '00089999999999999999'])->assertNotFound();
});

test('a card on another account is refused and stays there', function (): void {
    [, $token] = WdbCabinet::issue('Cab', null);
    $other = Player::query()->create(['user_id' => User::factory()->create()->id]);
    GameCard::query()->create(['access_code' => '22222222222222222222', 'baid' => $other->baid]);
    $user = User::factory()->create();

    cardLinkPoll($token);
    $this->actingAs($user)->post('/waddamburo/settings/cards', ['code' => '123456'])->assertSessionHasNoErrors();
    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/wdb/cards', ['access_code' => '22222222222222222222'])->assertNotFound();

    expect(GameCard::query()->find('22222222222222222222')->baid)->toBe($other->baid);
});

test('a typed access code replaces the card, and a guest card moves over', function (): void {
    $user = User::factory()->create();
    $guest = Player::query()->create([]);
    GameCard::query()->create(['access_code' => '33333333333333333333', 'baid' => $guest->baid]);

    $this->actingAs($user)->post('/waddamburo/settings/cards', ['code' => '4444 4444 4444 4444 4444'])->assertSessionHasNoErrors();
    $player = $user->player()->first();
    expect($player->card()->value('access_code'))->toBe('44444444444444444444');

    $this->actingAs($user)->post('/waddamburo/settings/cards', ['code' => '33333333333333333333'])->assertSessionHasNoErrors();
    expect(GameCard::query()->where('baid', $player->baid)->pluck('access_code')->all())->toBe(['33333333333333333333'])
        ->and(GameCard::query()->find('44444444444444444444'))->toBeNull();
});

test('a wrong code and a Zucchini cabinet code are refused', function (): void {
    config()->set('taiko_green.zucchini_api_token_hashes', [hash('sha256', 'official-token')]);
    $this->withHeader('Authorization', 'Bearer official-token')
        ->post('/api/zucchini/pairing', ['cabinet_id' => '1234abcd', 'state' => 'attract', 'accepting' => '1'])->assertOk();

    $this->actingAs(User::factory()->create())->post('/waddamburo/settings/cards', ['code' => '123456'])
        ->assertSessionHasErrors(['code' => 'This cabinet does not link cards. Only Waddamburo cabinets whose operator allows it do.']);
    $this->actingAs(User::factory()->create())->post('/waddamburo/settings/cards', ['code' => '654321'])
        ->assertSessionHasErrors(['code' => 'That code is invalid or has expired. Codes change every 30 seconds.']);
    $this->actingAs(User::factory()->create())->post('/waddamburo/settings/cards', ['code' => '12'])->assertSessionHasErrors('code');
});

test('a game starting drops the link, and the card then only logs in', function (): void {
    [, $token] = WdbCabinet::issue('Cab', null);
    $user = User::factory()->create();
    $session = cardLinkPoll($token)['session'];
    $this->actingAs($user)->post('/waddamburo/settings/cards', ['code' => '123456'])->assertSessionHasNoErrors();

    expect(cardLinkPoll($token, $session, 'entry'))->status->toBe('active');
    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/wdb/cards', ['access_code' => '00081234567890123456'])->assertNotFound();
    expect(GameCard::query()->find('00081234567890123456'))->toBeNull();
});

test('a cabinet links one card every two minutes, only on its attract screen and only when its operator allows it', function (): void {
    [, $token] = WdbCabinet::issue('Cab', null);
    $session = cardLinkPoll($token, links: '0')['session'];
    $this->actingAs(User::factory()->create())->post('/waddamburo/settings/cards', ['code' => '123456'])
        ->assertSessionHasErrors(['code' => 'This cabinet does not link cards. Only Waddamburo cabinets whose operator allows it do.']);

    cardLinkPoll($token, $session, 'entry');
    $this->actingAs(User::factory()->create())->post('/waddamburo/settings/cards', ['code' => '123456'])
        ->assertSessionHasErrors(['code' => 'This cabinet is in use. Cards link only while it shows its demo screens, with no game being started or played.']);

    cardLinkPoll($token, $session);
    $this->actingAs(User::factory()->create())->post('/waddamburo/settings/cards', ['code' => '123456'])->assertSessionHasNoErrors();
    foreach (range(1, 8) as $poll) { // the link runs out (the cabinet polls every few seconds)
        $this->travel(8)->seconds();
        $state = cardLinkPoll($token, $session);
    }
    expect($state)->status->toBe('active');
    $this->actingAs(User::factory()->create())->post('/waddamburo/settings/cards', ['code' => '123456'])
        ->assertSessionHasErrors(['code' => 'This cabinet linked a card a moment ago. Try again in a couple of minutes.']);
});

test('a card replaces only the card of its kind', function (): void {
    $user = User::factory()->create();
    $codes = app(MifareAccessCodeService::class);
    $old = $codes->generate(0, 1);
    $newer = $codes->generate(1, 2);
    foreach ([$old, '00081111111111111111', '51234567890123456789', $newer] as $code) {
        $this->travel(1)->seconds();
        $this->actingAs($user)->post('/waddamburo/settings/cards', ['code' => $code])->assertSessionHasNoErrors();
    }

    // A FeliCa Banapassport (5...) is an "other" card too: Zucchini takes MIFARE-encodable codes only.
    expect($user->player()->first()->cards()->pluck('access_code')->all())->toBe(['51234567890123456789', $newer]);
});
