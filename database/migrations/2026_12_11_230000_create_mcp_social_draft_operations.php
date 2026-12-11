<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('mcp_social_draft_operations',function(Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->constrained('users')->cascadeOnDelete();
            $table->char('key_hash',64);
            $table->char('request_hash',64);
            $table->text('receipt');
            $table->timestamp('created_at');
            $table->unique(['actor_id','key_hash'],'mcp_social_draft_actor_key_unique');
        });
    }
    public function down(): void {
        Schema::dropIfExists('mcp_social_draft_operations');
    }
};
