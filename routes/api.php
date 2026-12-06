<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminNotificationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoadDefectAnalysisController;
use App\Http\Controllers\ReportRepostController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
| All routes here return JSON only (NO views / NO blade)
*/

/* =========================
   AUTH ROUTES (PUBLIC)
========================= */
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

/* =========================
   PROTECTED ROUTES (SANCTUM)
========================= */
Route::middleware('auth:sanctum')->group(function () {

    /* USER */
    Route::get('/me', [AuthController::class, 'me']);
    Route::patch('/profile', [AuthController::class, 'updateProfile']);
    Route::post('/logout', [AuthController::class, 'logout']);

    /* ADMIN ONLY */
    Route::middleware('admin')->group(function () {
        Route::get('/users', [AuthController::class, 'users']);
        Route::patch('/users/{user}', [AuthController::class, 'updateUser']);
        Route::get('/reports', [ReportController::class, 'index']);
        Route::delete('/reports/{id}', [ReportController::class, 'destroy']);

        Route::get('/admin/notifications', [AdminNotificationController::class, 'index']);
        Route::post('/admin/notifications/read-all', [AdminNotificationController::class, 'markAllRead']);
        Route::post('/admin/notifications/{id}/read', [AdminNotificationController::class, 'markRead']);
    });

    /* REPORTS */
    Route::post('/road-defects/analyze', [RoadDefectAnalysisController::class, 'analyze']);

    Route::prefix('reports')->group(function () {
        Route::get('/map', [ReportController::class, 'map']);
        Route::get('/nearby', [ReportController::class, 'nearby']);
        Route::post('/{id}/reposts', [ReportRepostController::class, 'store']);
        Route::delete('/{id}/reposts', [ReportRepostController::class, 'destroy']);
        Route::post('/', [ReportController::class, 'store']);
        // Owner or admin; enforced by ReportPolicy.
        Route::patch('/{id}', [ReportController::class, 'update']);
    });

    /* USER REPORTS */
    Route::get('/my-reports', [ReportController::class, 'myReports']);
});
