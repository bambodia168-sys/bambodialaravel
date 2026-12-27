<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tracking_conversation_topics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('marketplace_order_id')->constrained('marketplace_orders')->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('title', 80);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['marketplace_order_id', 'archived_at'], 'tracking_topics_order_archive');
        });
        Schema::table('service_inquiry_messages', function (Blueprint $table): void {
            $table->foreignId('tracking_topic_id')->nullable()->constrained('tracking_conversation_topics')->nullOnDelete();
            $table->index(['service_inquiry_id', 'tracking_topic_id', 'id'], 'tracking_message_topic_cursor');
        });
    }

    public function down(): void
    {
        Schema::table('service_inquiry_messages', function (Blueprint $table): void {
            $table->dropIndex('tracking_message_topic_cursor');
            $table->dropConstrainedForeignId('tracking_topic_id');
        });
        Schema::dropIfExists('tracking_conversation_topics');
    }
};
