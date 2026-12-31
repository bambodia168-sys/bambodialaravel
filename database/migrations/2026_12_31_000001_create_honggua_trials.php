<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('honggua_trials', function (Blueprint $table) {
            $table->string('product_id', 9);
            $table->char('device_digest', 64);
            $table->unsignedBigInteger('started_at_ms');
            $table->primary(['product_id', 'device_digest']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('honggua_trials');
    }
};
