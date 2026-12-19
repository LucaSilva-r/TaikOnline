<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('uploads a picture as the profile picture, cropped to its centre square', function (): void {
    Storage::fake('public');
    $user = User::factory()->create();

    $this->actingAs($user)->post('/green/settings/avatar', ['image' => UploadedFile::fake()->image('me.jpg', 800, 600)])
        ->assertRedirect()->assertSessionHasNoErrors();

    $user->refresh();
    expect($user->avatar)->toStartWith("/storage/avatars/{$user->id}.png?v=");
    [$width, $height] = getimagesizefromstring(Storage::disk('public')->get("avatars/{$user->id}.png"));
    expect([$width, $height])->toBe([512, 512]);
});

it('rejects a file that is not an image', function (): void {
    Storage::fake('public');
    $user = User::factory()->create();

    $this->actingAs($user)->post('/green/settings/avatar', ['image' => UploadedFile::fake()->create('notes.txt', 4, 'text/plain')])
        ->assertSessionHasErrors('image');
    expect($user->refresh()->avatar)->toBeNull();
});

it('rejects GIF pictures', function (): void {
    Storage::fake('public');
    $user = User::factory()->create();

    $this->actingAs($user)->post('/green/settings/avatar', ['image' => UploadedFile::fake()->image('me.gif', 64, 64)])
        ->assertSessionHasErrors('image');
    expect($user->refresh()->avatar)->toBeNull();
});

it('removes the profile picture', function (): void {
    Storage::fake('public');
    $user = User::factory()->create();
    $this->actingAs($user)->post('/green/settings/avatar', ['image' => UploadedFile::fake()->image('me.png', 64, 64)]);

    $this->actingAs($user)->delete('/green/settings/avatar')->assertRedirect();

    expect($user->refresh()->avatar)->toBeNull();
    Storage::disk('public')->assertMissing("avatars/{$user->id}.png");
});
