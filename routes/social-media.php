<?php

use App\Http\Controllers\Dashboard\SocialMediaController;
use Illuminate\Support\Facades\Route;

Route::prefix('social-media')->name('dashboard.social-media.')
    ->middleware(['role:super_admin,admin','capability:social_media_manager'])
    ->group(function (): void {
        Route::get('/', [SocialMediaController::class,'overview'])->name('overview');
        Route::get('/create', [SocialMediaController::class,'create'])->name('create');
        Route::get('/posts', [SocialMediaController::class,'index'])->name('posts');
        Route::get('/pages', [SocialMediaController::class,'pages'])->name('pages');
        Route::post('/posts', [SocialMediaController::class,'store'])->middleware('throttle:15,1')->name('store');
        Route::get('/posts/{post}', [SocialMediaController::class,'show'])->whereNumber('post')->name('show');
        Route::patch('/posts/{post}', [SocialMediaController::class,'update'])->whereNumber('post')->middleware('throttle:15,1')->name('update');
        Route::post('/posts/{post}/duplicate', [SocialMediaController::class,'duplicate'])->whereNumber('post')->middleware('throttle:10,1')->name('duplicate');
        Route::delete('/posts/{post}', [SocialMediaController::class,'destroy'])->whereNumber('post')->middleware('throttle:10,1')->name('destroy');
    });
