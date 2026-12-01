<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\CareerController;
use App\Http\Controllers\InterestAnswerController;


Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Protected authentication routes
Route::middleware('auth:sanctum')->group(function () {

    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/user', function (Request $request) {
        return response()->json([
            'success' => true,
            'user' => $request->user(),
        ]);
    });
Route::get('/profile', [ProfileController::class, 'show']);
Route::patch('/profile', [ProfileController::class, 'update']);

// Projects API
Route::post('/projects', [ProjectController::class, 'store']);
Route::get('/projects', [ProjectController::class, 'index']);
Route::get('/projects/{id}', [ProjectController::class, 'show']);
Route::patch('/projects/{id}', [ProjectController::class, 'update']);
Route::delete('/projects/{id}', [ProjectController::class, 'destroy']);

    Route::get('/career-paths', [CareerController::class, 'index']);
    Route::get('/career-paths/{pathId}', [CareerController::class, 'show'])->whereNumber('pathId');
    Route::get('/career-matches', [CareerController::class, 'recommendations']);
    Route::get('/career-selection', [CareerController::class, 'selection']);
    Route::put('/career-selection', [CareerController::class, 'select']);
    Route::get('/interest-questions', [InterestAnswerController::class, 'questions']);
    Route::get('/interest-answers', [InterestAnswerController::class, 'index']);
    Route::put('/interest-answers', [InterestAnswerController::class, 'save']);
});
