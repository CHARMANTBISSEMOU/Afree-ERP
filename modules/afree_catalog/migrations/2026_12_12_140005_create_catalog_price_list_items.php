<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('catalog_price_list_items', function (Blueprint $t): void {
            $this->identity($t);
            $t->uuid('product_id');
            $t->uuid('price_list_id');
            $t->string('customer_id',120)->nullable();
            $t->decimal('min_qty',12,3);
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->decimal('unit_price',12,2);
            $t->index(['organization_id','product_id','min_qty']);
            foreach (['product_id'=>'products','price_list_id'=>'price_lists'] as $column=>$target) {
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
        Schema::dropIfExists('catalog_price_list_items');
    }
};
