<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('service_inquiry_messages', function (Blueprint $table): void {
            $table->boolean('tracking_managed')->default(false);
            $table->unsignedInteger('tracking_revision')->default(0);
            $table->timestamp('tracking_edited_at')->nullable();
            $table->timestamp('tracking_withdrawn_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('service_inquiry_messages', fn (Blueprint $table) =>
            $table->dropColumn(['tracking_managed','tracking_revision','tracking_edited_at','tracking_withdrawn_at']));
    }
};
