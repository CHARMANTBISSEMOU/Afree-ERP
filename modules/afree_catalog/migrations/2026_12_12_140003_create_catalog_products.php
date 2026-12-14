<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('catalog_products', function (Blueprint $t): void {
            $this->identity($t);
            $t->string('sku', 80);
            $t->string('name', 160);
            $t->text('description')->nullable();
            $t->string('type', 16);
            $t->uuid('category_id')->nullable();
            $t->uuid('unit_id');
            $t->uuid('tax_rate_id')->nullable();
            $t->string('barcode', 80)->nullable();
            $t->string('image_url', 500)->nullable();
            $t->decimal('standard_price', 12, 2);
            $t->decimal('purchase_cost', 12, 2)->nullable();
            $t->string('currency', 3);
            $t->timestamp('archived_at')->nullable();
            $t->unique(['organization_id','sku']);
            $t->unique(['organization_id','barcode']);
            $t->index(['organization_id','type','archived_at']);
            foreach (['category_id'=>'categories','unit_id'=>'units','tax_rate_id'=>'tax_rates'] as $column=>$target) {
                $t->foreign(['organization_id',$column])->references(['organization_id','id'])->on('catalog_'.$target);
            }
        });
    }

    private function identity(Blueprint $t): void
    {
        $t->uuid('id')->primary();
        $t->uuid('organization_id');
        $t->timestamps();
        $t->unique(['organization_id','id']);
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_products');
    }
};
