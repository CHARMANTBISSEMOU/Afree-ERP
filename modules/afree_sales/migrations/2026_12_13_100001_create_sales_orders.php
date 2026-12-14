<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sales_orders', function (Blueprint $t): void {
            $this->identity($t);
            $t->string('number', 40);
            $t->uuid('quote_id')->nullable();
            $t->uuid('customer_id');
            $t->string('customer_name', 160);
            $t->string('customer_reference', 80)->nullable();
            $t->string('customer_tax_id', 80)->nullable();
            $t->json('billing_address_snapshot')->nullable();
            $t->unsignedSmallInteger('payment_term_days')->default(0);
            $t->string('status', 24);
            $t->string('currency', 3);
            $t->decimal('subtotal', 18, 4);
            $t->decimal('tax_total', 18, 4);
            $t->decimal('total', 18, 4);
            $t->timestamp('validated_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->string('cancel_reason', 255)->nullable();
            $t->unique(['organization_id','number']);
            $t->unique(['organization_id','quote_id']);
            $t->index(['organization_id','status']);
            $t->index(['organization_id','customer_id']);
            $t->foreign(['organization_id','quote_id'])
                ->references(['organization_id','id'])->on('sales_quotes');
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
        Schema::dropIfExists('sales_orders');
    }
};

