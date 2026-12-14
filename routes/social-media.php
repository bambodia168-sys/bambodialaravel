<?php

use App\Http\Controllers\Dashboard\SocialMediaController;
use App\Http\Controllers\Dashboard\SocialMediaConnectionController;
use App\Http\Controllers\Dashboard\SocialMediaAttachmentController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Dashboard\SocialMediaPublicationController;

Route::prefix('social-media')->name('dashboard.social-media.')
    ->middleware(['role:super_admin,admin','capability:social_media_manager'])
    ->group(function (): void {
        Route::get('/', [SocialMediaController::class,'overview'])->name('overview');
        Route::get('/listings', [\App\Http\Controllers\Dashboard\SocialMediaListingController::class,'index'])->name('listings');
        Route::middleware(['capability:social_media_publish','throttle:10,1'])->group(function (): void {
            Route::get('/listings/{type}/{publicId}/telegram',[\App\Http\Controllers\Dashboard\TelegramListingController::class,'preview'])->where('publicId','[0-9]{9}')->name('listings.telegram.preview');
            Route::post('/listings/{type}/{publicId}/telegram',[\App\Http\Controllers\Dashboard\TelegramListingController::class,'publish'])->where('publicId','[0-9]{9}')->name('listings.telegram.publish');
        });
        Route::get('/listings/search', [\App\Http\Controllers\Dashboard\SocialMediaListingController::class,'search'])->middleware('throttle:60,1')->name('listings.search');
        Route::get('/short-links', [\App\Http\Controllers\Dashboard\ShortLinkManagerController::class,'index'])->name('short-links.index');
        Route::post('/short-links', [\App\Http\Controllers\Dashboard\ShortLinkManagerController::class,'store'])->middleware('throttle:15,1')->name('short-links.store');
        Route::patch('/short-links/{link}/availability', [\App\Http\Controllers\Dashboard\ShortLinkManagerController::class,'availability'])->whereNumber('link')->middleware('throttle:10,1')->name('short-links.availability');
        Route::prefix('mcp-approval')->name('mcp.')->middleware(['auth:web','role:super_admin','capability:social_media_publish','throttle:5,1'])->group(function (): void {
            Route::get('/', [\App\Http\Controllers\Dashboard\McpSocialApprovalController::class,'index'])->name('index');
            Route::post('/review', [\App\Http\Controllers\Dashboard\McpSocialApprovalController::class,'review'])->name('review');
            Route::post('/approve', [\App\Http\Controllers\Dashboard\McpSocialApprovalController::class,'approve'])->name('approve');
        });
        Route::get('/create', [SocialMediaController::class,'create'])->name('create');
        Route::get('/posts', [SocialMediaController::class,'index'])->name('posts');
        Route::middleware(['capability:social_media_publish','throttle:10,1'])->group(function (): void {
            Route::post('/posts/{post}/confirm',[SocialMediaPublicationController::class,'confirm'])->whereNumber('post')->name('confirm');
            Route::post('/posts/{post}/reschedule',[SocialMediaPublicationController::class,'reschedule'])->whereNumber('post')->name('reschedule');
            Route::post('/posts/{post}/cancel',[SocialMediaPublicationController::class,'cancel'])->whereNumber('post')->name('cancel');
            Route::post('/posts/{post}/publications/{publication}/check',[SocialMediaPublicationController::class,'check'])->whereNumber('post')->whereNumber('publication')->name('check');
            Route::post('/connect-telegram',[\App\Http\Controllers\Dashboard\TelegramComposerController::class,'connect'])->name('connect-telegram');
            Route::post('/connect/{provider}',[SocialMediaConnectionController::class,'begin'])->whereIn('provider',['facebook','linkedin','linkedin_member'])->block()->name('connect');
            Route::get('/connect/{provider}/callback',[SocialMediaConnectionController::class,'callback'])->whereIn('provider',['facebook','linkedin','linkedin_member'])->block()->name('callback');
            Route::get('/select-pages',[SocialMediaConnectionController::class,'select'])->block()->name('select-pages');
            Route::post('/select-pages',[SocialMediaConnectionController::class,'save'])->block()->name('save-pages');
            Route::post('/pages/{page}/disconnect',[SocialMediaConnectionController::class,'disconnect'])->whereNumber('page')->name('disconnect');
        });
        Route::get('/posts/{post}/media',[SocialMediaAttachmentController::class,'index'])->whereNumber('post')->name('media.index');
        Route::post('/posts/{post}/media',[SocialMediaAttachmentController::class,'store'])->whereNumber('post')->middleware('throttle:12,1')->name('media.store');
        Route::get('/posts/{post}/media/{attachment}',[SocialMediaAttachmentController::class,'preview'])->whereNumber('post')->whereNumber('attachment')->name('media.preview');
        Route::delete('/posts/{post}/media/{attachment}',[SocialMediaAttachmentController::class,'destroy'])->whereNumber('post')->whereNumber('attachment')->middleware('throttle:12,1')->name('media.destroy');
        Route::get('/posts/{post}/preview',[SocialMediaController::class,'preview'])->whereNumber('post')->name('preview');
        Route::get('/pages', [SocialMediaController::class,'pages'])->name('pages');
        Route::post('/posts', [SocialMediaController::class,'store'])->middleware('throttle:15,1')->name('store');
        Route::get('/posts/{post}', [SocialMediaController::class,'show'])->whereNumber('post')->name('show');
        Route::patch('/posts/{post}', [SocialMediaController::class,'update'])->whereNumber('post')->middleware('throttle:15,1')->name('update');
        Route::post('/posts/{post}/duplicate', [SocialMediaController::class,'duplicate'])->whereNumber('post')->middleware('throttle:10,1')->name('duplicate');
        Route::delete('/posts/{post}', [SocialMediaController::class,'destroy'])->whereNumber('post')->middleware('throttle:10,1')->name('destroy');
    });
