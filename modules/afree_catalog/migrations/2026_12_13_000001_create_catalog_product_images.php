<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('catalog_product_images', function (Blueprint $table): void {
            $table->uuid('organization_id');
            $table->uuid('product_id');
            $table->string('mime', 32);
            $table->text('content');
            $table->primary(['organization_id', 'product_id']);
            $table->foreign(['organization_id', 'product_id'])
                ->references(['organization_id', 'id'])->on('catalog_products')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_product_images');
    }
};
