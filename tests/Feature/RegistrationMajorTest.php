<?php

it('accepts an optional academic major at registration', function (array $extra, int $status) {
    $response = $this->postJson('/api/register', $extra + [
        'full_name' => 'Test Student',
        'email' => 'student@example.test',
        'password' => 'example-password',
        'password_confirmation' => 'example-password',
    ])->assertStatus($status);

    if ($status === 422) {
        $response->assertJsonValidationErrors('academic_major');
        $this->assertDatabaseMissing('users', ['email' => 'student@example.test']);

        return;
    }

    $major = $extra['academic_major'] ?? null;
    $response->assertJsonPath('user.academic_major', $major);
    $this->assertDatabaseHas('users', ['email' => 'student@example.test', 'academic_major' => $major]);
})->with([
    'major provided' => [['academic_major' => 'Computer Science'], 201],
    'major omitted' => [[], 201],
    'major exceeds 255 characters' => [['academic_major' => str_repeat('a', 256)], 422],
]);
