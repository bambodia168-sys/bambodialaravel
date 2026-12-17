<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feature_flags', function (Blueprint $table): void {
            $table->unsignedBigInteger('revision')->default(0);
        });
        Schema::create('feature_flag_changes', function (Blueprint $table): void {
            $table->id();
            $table->string('feature_key',80)->index();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('from_enabled');
            $table->boolean('to_enabled');
            $table->unsignedBigInteger('revision_before');
            $table->unsignedBigInteger('revision_after');
            $table->string('source',20);
            $table->string('reason',240);
            $table->unsignedBigInteger('rollback_of_id')->nullable();
            $table->unsignedBigInteger('schedule_id')->nullable();
            $table->timestamp('created_at')->index();
            $table->unique(['feature_key','revision_after']);
        });
        Schema::create('feature_flag_schedules', function (Blueprint $table): void {
            $table->id();
            $table->string('feature_key',80)->index();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('expected_enabled');
            $table->boolean('target_enabled');
            $table->unsignedBigInteger('expected_revision');
            $table->string('reason',240);
            $table->string('status',20)->default('pending');
            $table->string('outcome',240)->nullable();
            $table->timestamp('scheduled_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->index(['status','scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_flag_schedules');
        Schema::dropIfExists('feature_flag_changes');
        Schema::table('feature_flags', function (Blueprint $table): void {
            $table->dropColumn('revision');
        });
    }
};
