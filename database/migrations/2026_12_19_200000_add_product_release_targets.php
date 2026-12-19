<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_file_versions', function (Blueprint $table): void {
            $table->string('target',24)->default('universal');
            $table->boolean('shared_update')->default(false);
            $table->unique(['marketplace_listing_id','version','target'], 'product_release_version_target_unique');
        });
        // Keep the product-id prefix indexed before removing the former unique
        // constraint; this is important for MySQL foreign key indexes.
        foreach (Schema::getIndexes('product_file_versions') as $index) {
            if ($index['unique'] && $index['columns'] === ['marketplace_listing_id','version']) {
                Schema::table('product_file_versions', fn (Blueprint $table) => $table->dropUnique($index['name']));
            }
        }
    }

    public function down(): void
    {
        // Refuse a destructive rollback if multiple targets now use the same version.
        Schema::table('product_file_versions', function (Blueprint $table): void {
            $table->unique(['marketplace_listing_id','version'], 'product_release_version_unique');
        });
        Schema::table('product_file_versions', function (Blueprint $table): void {
            $table->dropUnique('product_release_version_target_unique');
            $table->dropColumn(['target','shared_update']);
        });
    }
};
