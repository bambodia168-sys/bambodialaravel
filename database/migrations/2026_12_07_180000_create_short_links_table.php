<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('short_links', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 8)->unique();
            $table->text('original_url');
            $table->char('url_hash', 64);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->boolean('tracking_enabled')->default(false);
            $table->unsignedBigInteger('click_count')->default(0);
            $table->timestamps();
            $table->unique(['created_by', 'url_hash', 'tracking_enabled'], 'short_links_owner_destination_tracking_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('short_links');
    }
};
