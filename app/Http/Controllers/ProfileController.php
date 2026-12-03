<?php

namespace App\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    // Get the logged-in student's profile
    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Profile retrieved successfully.',
            'user' => $this->profile($request),
        ], 200);
    }

    // Update the logged-in student's profile
    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($request->user())],
            'full_name' => 'sometimes|required|string|max:255',
            'academic_major' => 'sometimes|nullable|string|max:255',
        ]);

        if (empty($validated)) {
            return response()->json([
                'success' => false,
                'message' => 'Please provide at least one field to update.',
            ], 422);
        }

        $user = $request->user();
        $user->fill($validated);
        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        try {
            $user->save();
        } catch (UniqueConstraintViolationException $exception) {
            if (! $user->isDirty('email')) {
                throw $exception;
            }

            throw ValidationException::withMessages(['email' => 'The email has already been taken.']);
        }

        return response()->json([
            'success' => true,
            'message' => 'Profile updated successfully.',
            'user' => $this->profile($request),
        ], 200);
    }

    public function avatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1024', 'dimensions:max_width=4096,max_height=4096'],
        ]);

        $file = $request->file('avatar');
        $contents = $file->get();
        if ($contents === false) {
            throw ValidationException::withMessages(['avatar' => 'The uploaded picture could not be read. Please upload it again.']);
        }

        $url = 'data:'.$file->getMimeType().';base64,'.base64_encode($contents);
        DB::table('profile_avatars')->upsert([
            'user_id' => $request->user()->getKey(),
            'avatar_url' => $url,
        ], ['user_id'], ['avatar_url']);

        return response()->json(['success' => true, 'avatar_url' => $url]);
    }

    /** @return array<string, mixed> */
    private function profile(Request $request): array
    {
        $user = $request->user();

        return $user->toArray() + [
            'avatar_url' => DB::table('profile_avatars')->where('user_id', $user->getKey())->value('avatar_url'),
        ];
    }
}
