<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->student = User::create(['full_name' => 'Student', 'email' => 'student@example.test', 'password_hash' => 'test-password']);
});

it('persists a new login address and rejects duplicate addresses', function () {
    Sanctum::actingAs($this->student);
    User::create(['full_name' => 'Other', 'email' => 'other@example.test', 'password_hash' => 'test-password']);
    $this->patchJson('/api/profile', ['email' => 'other@example.test'])->assertUnprocessable();
    $this->patchJson('/api/profile', ['email' => 'student@example.test'])->assertOk();
    $this->patchJson('/api/profile', ['email' => 'new@example.test'])->assertOk();
    $this->getJson('/api/profile')->assertJsonPath('user.email', 'new@example.test');
    $this->postJson('/api/login', ['email' => 'new@example.test', 'password' => 'test-password'])->assertOk();
});

it('stores an avatar across requests and retains it after an invalid upload', function () {
    $this->postJson('/api/profile/avatar')->assertUnauthorized();
    Sanctum::actingAs($this->student);
    $this->getJson('/api/profile')->assertJsonPath('user.avatar_url', null);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScLbtAAAAABJRU5ErkJggg==');
    $avatar = UploadedFile::fake()->createWithContent('avatar.png', $png);
    $url = 'data:image/png;base64,'.base64_encode($png);
    $this->postJson('/api/profile/avatar', ['avatar' => $avatar])->assertOk()->assertJsonPath('avatar_url', $url);
    $this->postJson('/api/profile/avatar', ['avatar' => UploadedFile::fake()->createWithContent('bad.png', 'invalid')])->assertUnprocessable();
    $this->getJson('/api/profile')->assertJsonPath('user.avatar_url', $url);
});
