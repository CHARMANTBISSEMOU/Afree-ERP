<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('catalog_categories', function (Blueprint $table): void {
            $table->string('reference_prefix', 8)->nullable();
            $table->unique(['organization_id','reference_prefix'], 'catalog_category_reference_prefix_unique');
        });
    }

    public function down(): void
    {
        Schema::table('catalog_categories', function (Blueprint $table): void {
            $table->dropUnique('catalog_category_reference_prefix_unique');
            $table->dropColumn('reference_prefix');
        });
    }
};
