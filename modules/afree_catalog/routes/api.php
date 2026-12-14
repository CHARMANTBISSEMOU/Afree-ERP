<?php
use Afree\Base\Security\RequireActiveOrganization;
use Afree\Catalog\CatalogAccess;
use Afree\Catalog\Http\Controllers\{CatalogController, SettingsController};
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', RequireActiveOrganization::class, CatalogAccess::class])->group(function () {
    Route::prefix('api/v1/catalog')->name('catalog.api.')->group(function () {
        Route::get('products', [CatalogController::class, 'index'])->name('products.index');
        Route::post('products', [CatalogController::class, 'save'])->name('products.store');
        Route::get('products/{id}', [CatalogController::class, 'show'])->whereUuid('id')->name('products.show');
        Route::patch('products/{id}', [CatalogController::class, 'save'])->whereUuid('id')->name('products.update');
        Route::post('products/{id}/archive', [CatalogController::class, 'archive'])->whereUuid('id')->name('products.archive');
        Route::get('products/{id}/price', [CatalogController::class, 'price'])->whereUuid('id')->name('products.price');
        Route::get('{resource}', [SettingsController::class, 'index'])->name('resources.index');
        Route::get('{resource}/{id}', [SettingsController::class, 'show'])->whereIn('resource', ['categories','price-lists'])->whereUuid('id')->name('resources.show');
        Route::post('{resource}', [SettingsController::class, 'save'])->name('resources.store');
        Route::patch('{resource}/{id}', [SettingsController::class, 'save'])->whereUuid('id')->name('resources.update');
    });
});
