<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('order_tracking_resources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('marketplace_order_id')->constrained('marketplace_orders')->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('kind', 24);
            $table->string('title', 160);
            $table->string('url', 2048);
            $table->string('status', 20)->default('reference');
            $table->date('measured_on')->nullable();
            $table->unsignedTinyInteger('performance_score')->nullable();
            $table->unsignedInteger('lcp_ms')->nullable();
            $table->unsignedInteger('tbt_ms')->nullable();
            $table->unsignedInteger('ttfb_ms')->nullable();
            $table->timestamps();
            $table->index(['marketplace_order_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_tracking_resources');
    }
};
