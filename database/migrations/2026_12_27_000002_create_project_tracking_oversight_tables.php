<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('order_tracking_oversight', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('marketplace_order_id')->unique()->constrained('marketplace_orders')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('state', 24)->default('monitoring');
            $table->string('priority', 16)->default('normal');
            $table->date('follow_up_on')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['archived_at', 'follow_up_on']);
        });
        Schema::create('order_tracking_oversight_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('marketplace_order_id')->constrained('marketplace_orders')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('audience', 16)->nullable();
            $table->timestamp('created_at');
            $table->index(['marketplace_order_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_tracking_oversight_events');
        Schema::dropIfExists('order_tracking_oversight');
    }
};
