<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('catalog_categories', function (Blueprint $t): void {
            $this->identity($t);
            $t->string('name', 120);
            $t->uuid('parent_id')->nullable();
            $t->unique(['organization_id','name']);
            $t->foreign(['organization_id','parent_id'])->references(['organization_id','id'])->on('catalog_categories');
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
        Schema::dropIfExists('catalog_categories');
    }
};
