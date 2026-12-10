<?php

use App\Http\Controllers\Api\AttractionController;
use App\Http\Controllers\Api\AuthUserController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\BusinessController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\FavoriteController;
use App\Http\Controllers\Api\ItineraryController;
use App\Http\Controllers\Api\ItineraryItemController;
use App\Http\Controllers\Api\PostCommentController;
use App\Http\Controllers\Api\PostController;
use App\Http\Controllers\Api\ProvinceController;
use App\Http\Controllers\Api\SocialAuthController;
use App\Http\Controllers\Api\TestimonialController;
use App\Http\Middleware\CheckAuthStatus;
use Illuminate\Support\Facades\Route;

/*
* Public Routes
*/
Route::prefix('auth')->group(function (): void {
    Route::post('register', [AuthUserController::class, 'register']);
    Route::post('login', [AuthUserController::class, 'login']);

    Route::prefix('social/{provider}')
        ->middleware('throttle:20,1')
        ->name('auth.social.')
        ->group(function (): void {
            Route::get('redirect', [SocialAuthController::class, 'redirect'])->name('redirect');
            Route::get('callback', [SocialAuthController::class, 'callback'])->name('callback');
            Route::post('token', [SocialAuthController::class, 'loginWithToken'])->name('token');
        });
});

Route::apiResource('provinces', ProvinceController::class)->only(['index', 'show']);
Route::apiResource('categories', CategoryController::class)->only(['index', 'show']);
Route::apiResource('attractions', AttractionController::class)->only(['index', 'show']);
Route::apiResource('businesses', BusinessController::class)->only(['index', 'show']);
Route::apiResource('events', EventController::class)->only(['index', 'show']);
Route::apiResource('posts', PostController::class)->only(['index', 'show']);
Route::get('posts/{post}/comments', [PostCommentController::class, 'index']);
Route::apiResource('testimonials', TestimonialController::class)->only(['index', 'show']);

/*
* Protected Routes
* (Requires Passport Bearer Token & Active Status)
*/
Route::middleware(['auth:api', CheckAuthStatus::class])->group(function (): void {
    // User
    Route::put('update-password', [AuthUserController::class, 'updatePassword']);
    Route::put('update-me', [AuthUserController::class, 'updateAuthUser']);
    Route::get('me', [AuthUserController::class, 'authorizeUser']);
    Route::get('logout', [AuthUserController::class, 'logout']);

    // Tourism Write & Personal User Resources
    Route::apiResource('attractions', AttractionController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('businesses', BusinessController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('bookings', BookingController::class);
    Route::get('owner/bookings', [BookingController::class, 'ownerBookings']);
    Route::post('bookings/{booking}/confirm', [BookingController::class, 'confirm']);
    Route::post('bookings/{booking}/cancel', [BookingController::class, 'cancel']);
    Route::post('itineraries/generate', [ItineraryController::class, 'generate'])
        ->middleware('throttle:10,1');
    Route::apiResource('itineraries', ItineraryController::class);
    Route::scopeBindings()->group(function (): void {
        Route::apiResource('itineraries.items', ItineraryItemController::class)
            ->only(['store', 'update', 'destroy']);
        Route::apiResource('posts.comments', PostCommentController::class)
            ->only(['store', 'destroy']);
    });

    Route::apiResource('posts', PostController::class)->only(['store', 'update', 'destroy']);
    Route::post('posts/{post}/like', [PostController::class, 'toggleLike']);

    // Favorites (Attractions, Businesses, Events)
    Route::get('favorites', [FavoriteController::class, 'index']);
    Route::post('favorites/toggle', [FavoriteController::class, 'toggle']);
    Route::delete('favorites/{favorite}', [FavoriteController::class, 'destroy']);
});
