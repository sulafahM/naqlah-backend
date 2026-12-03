<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    protected function numericRouteId(string $value): int
    {
        $id = filter_var(ltrim($value, '0') ?: '0', FILTER_VALIDATE_INT);

        abort_if($id === false, 404, 'Resource not found.');

        return $id;
    }

    protected function authenticatedUserId(Request $request): int
    {
        $user = $request->user();

        abort_if($user === null, 401, 'Unauthenticated.');

        return (int) $user->getAuthIdentifier();
    }
}
