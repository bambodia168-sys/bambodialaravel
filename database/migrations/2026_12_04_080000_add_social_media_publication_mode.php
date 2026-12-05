<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('social_media_publications',fn(Blueprint $table)=>$table->string('mode',16)->default('scheduled'));
    }
    public function down(): void {
        Schema::table('social_media_publications',fn(Blueprint $table)=>$table->dropColumn('mode'));
    }
};
