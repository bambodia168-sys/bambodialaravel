<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('bot_protection_metrics', function (Blueprint $table): void {
            $table->dateTime('bucket');
            $table->string('action', 24);
            $table->string('outcome', 32);
            $table->unsignedBigInteger('attempts')->default(0);
            $table->unsignedBigInteger('provider_calls')->default(0);
            $table->unsignedBigInteger('duration_ms')->default(0);
            $table->primary(['bucket','action','outcome']);
        });
        Schema::create('bot_protection_policies', function (Blueprint $table): void {
            $table->string('event', 64)->primary();
            $table->boolean('enabled');
            $table->unsignedInteger('threshold');
        });
        Schema::create('bot_protection_signals', function (Blueprint $table): void {
            $table->dateTime('bucket');
            $table->string('event', 64);
            $table->unsignedBigInteger('observed');
            $table->unsignedInteger('threshold');
            $table->dateTime('detected_at');
            $table->primary(['bucket','event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_protection_signals');
        Schema::dropIfExists('bot_protection_policies');
        Schema::dropIfExists('bot_protection_metrics');
    }
};
