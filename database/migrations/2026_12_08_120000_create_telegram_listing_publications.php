<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('telegram_listing_publications', function (Blueprint $table): void {
            $table->id();
            $table->string('listing_type', 16);
            $table->char('listing_public_id', 9);
            $table->string('chat_id', 24);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24);
            $table->text('body');
            $table->string('message_id', 24)->nullable();
            $table->timestamps();
            $table->unique(['listing_type','listing_public_id','chat_id'],'telegram_listing_destination_unique');
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('telegram_listing_publications');
    }
};
