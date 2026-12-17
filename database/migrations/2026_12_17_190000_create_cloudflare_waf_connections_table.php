<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cloudflare_waf_connections', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('zone_id', 32);
            $table->text('api_token');
            $table->json('snapshot')->nullable();
            $table->json('rule_fingerprints')->nullable();
            $table->string('last_status', 40)->default('pending');
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('attempted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cloudflare_waf_connections');
    }
};
