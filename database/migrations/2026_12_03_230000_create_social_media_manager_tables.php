<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('social_media_pages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('provider',20);
            $table->string('provider_page_id',191);
            $table->string('name',191);
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('disconnected_at')->nullable();
            $table->timestamps();
            $table->unique(['provider','provider_page_id']);
        });
        Schema::create('social_media_posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->json('page_ids');
            $table->unsignedBigInteger('version')->default(1);
            $table->string('status',20)->default('draft')->index();
            $table->timestamps();
        });
        Schema::create('social_media_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('post_id')->constrained('social_media_posts')->restrictOnDelete();
            $table->foreignId('media_asset_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->string('disk',32);
            $table->string('path',512);
            $table->string('mime',64);
            $table->unsignedBigInteger('bytes');
            $table->char('sha256',64);
            $table->unsignedTinyInteger('position');
            $table->timestamps();
            $table->unique(['post_id','position']);
        });
        Schema::create('social_media_publications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('post_id')->constrained('social_media_posts')->restrictOnDelete();
            $table->foreignId('page_id')->constrained('social_media_pages')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->char('approval_hash',64);
            $table->string('status',20)->default('scheduled');
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->string('provider_post_id',191)->nullable();
            $table->string('provider_video_id',191)->nullable();
            $table->text('processing_state')->nullable();
            $table->string('result_code',80)->nullable();
            $table->timestamps();
            $table->unique(['post_id','page_id']);
            $table->index(['status','scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_media_publications');
        Schema::dropIfExists('social_media_attachments');
        Schema::dropIfExists('social_media_posts');
        Schema::dropIfExists('social_media_pages');
    }
};
