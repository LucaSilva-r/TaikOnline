<?php

use App\Models\WdbCabinet;
use App\Services\MifareAccessCodeService;
use phpseclib3\Crypt\Blowfish;

// Made-up tables in the game's shapes (the real ones are server secrets): identity permutation, no add constant.
beforeEach(function (): void {
    $records = [];
    for ($profile = 0; $profile < 8; $profile++) {
        $records[] = bin2hex(pack('N', 300 + $profile).'30'.$profile."\0".implode(array_map('chr', range(0, 55))).pack('J', 0));
    }
    config()->set('taiko_green.nbgic_profile_records', implode(',', $records));
    config()->set('taiko_green.nbgic_profile_keys', implode(',', array_map(fn (int $p): string => str_repeat(sprintf('%02x', 0x41 + $p), 56), range(0, 7))));
    config()->set('taiko_green.mifare_key', 'A0A1A2A3A4A5');
});

// Block 1 as the card holds it: the byte-swapped card id, three zeros and an xor check, Blowfish-encrypted.
function banapassBlock(int $profile, int $cardId): string
{
    $plain = pack('V', $cardId)."\0\0\0";
    $plain .= chr(array_reduce(str_split($plain), fn (int $x, string $byte): int => $x ^ ord($byte), 0));
    $cipher = new Blowfish('ecb');
    $cipher->setKey(str_repeat(chr(0x41 + $profile), 56));
    $cipher->disablePadding();
    $swap = fn (string $b): string => strrev(substr($b, 0, 4)).strrev(substr($b, 4, 4));

    return "\x00\x02NBGIC".$profile.$swap($cipher->encrypt($swap($plain)));
}

test('an old MIFARE Banapassport block gives its printed access code', function (): void {
    $codes = app(MifareAccessCodeService::class);

    expect($codes->fromBlock(banapassBlock(3, 0x12345678)))->toBe($codes->generate(3, 0x12345678))
        ->and($codes->fromBlock(substr_replace(banapassBlock(3, 0x12345678), "\xff", 15, 1)))->toBeNull()
        ->and($codes->fromBlock(str_repeat("\0", 16)))->toBeNull();
});

test('cabinets get the MIFARE key and decode blocks; players do not', function (): void {
    [, $token] = WdbCabinet::issue('Cab', null);
    $cabinet = test()->withHeader('Authorization', "Bearer {$token}");

    $cabinet->getJson('/api/wdb/cards/mifare-key')->assertOk()->assertExactJson(['key' => 'a0a1a2a3a4a5']);
    $cabinet->postJson('/api/wdb/cards/mifare', ['block' => bin2hex(banapassBlock(5, 42))])
        ->assertOk()->assertExactJson(['access_code' => app(MifareAccessCodeService::class)->generate(5, 42)]);
    $cabinet->postJson('/api/wdb/cards/mifare', ['block' => str_repeat('00', 16)])->assertNotFound();
});
