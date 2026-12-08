<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('social_media_posts', function (Blueprint $table): void {
            $table->text('publishing_body')->nullable();
            $table->boolean('shorten_urls')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('social_media_posts', function (Blueprint $table): void {
            $table->dropColumn(['publishing_body', 'shorten_urls']);
        });
    }
};
