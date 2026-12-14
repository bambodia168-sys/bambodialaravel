<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('mcp_social_schedule_approvals',function(Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->constrained('users')->cascadeOnDelete();
            $table->char('reference_hash',64)->unique();
            $table->string('operation',32);
            $table->char('preview_digest',64);
            $table->timestamp('expires_at')->index();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('created_at');
        });
    }
    public function down(): void {Schema::dropIfExists('mcp_social_schedule_approvals');}
};
