<?php
use Afree\Base\Security\RequireActiveOrganization;
use Afree\Catalog\{CatalogAccess, CatalogController, SettingsController, SpecialPricesController};
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', RequireActiveOrganization::class, CatalogAccess::class])->group(function () {
    Route::prefix('espace/afree_catalog')->name('catalog.')->group(function () {
        Route::get('produits', [CatalogController::class, 'index'])->defaults('section', 'products')->name('products.index');
        Route::get('services', [CatalogController::class, 'index'])->defaults('section', 'services')->name('services.index');
        Route::get('nouveau-produit', [CatalogController::class, 'form'])->name('products.create');
        Route::get('nouveau-service', [CatalogController::class, 'form'])->name('services.create');
        Route::post('produits', [CatalogController::class, 'save'])->name('products.store');
        Route::get('produits/{id}', [CatalogController::class, 'show'])->whereUuid('id')->name('products.show');
        Route::get('produits/{id}/modifier', [CatalogController::class, 'form'])->whereUuid('id')->name('products.edit');
        Route::patch('produits/{id}', [CatalogController::class, 'save'])->whereUuid('id')->name('products.update');
        Route::post('produits/{id}/archiver', [CatalogController::class, 'archive'])->whereUuid('id')->name('products.archive');
        Route::get('tarifs-speciaux', [SpecialPricesController::class, 'index'])->name('special-prices.index');
        Route::post('tarifs-speciaux', [SpecialPricesController::class, 'save'])->name('special-prices.store');
        Route::get('parametres', [SettingsController::class, 'index'])->name('settings.index');
        Route::post('parametres/{resource}', [SettingsController::class, 'save'])->name('settings.store');
        Route::patch('parametres/{resource}/{id}', [SettingsController::class, 'save'])->whereUuid('id')->name('settings.update');
    });
    Route::prefix('api/v1/catalog')->name('catalog.api.')->group(function () {
        Route::get('products', [CatalogController::class, 'index'])->name('products.index');
        Route::post('products', [CatalogController::class, 'save'])->name('products.store');
        Route::get('products/{id}', [CatalogController::class, 'show'])->whereUuid('id')->name('products.show');
        Route::patch('products/{id}', [CatalogController::class, 'save'])->whereUuid('id')->name('products.update');
        Route::post('products/{id}/archive', [CatalogController::class, 'archive'])->whereUuid('id')->name('products.archive');
        Route::get('products/{id}/price', [CatalogController::class, 'price'])->whereUuid('id')->name('products.price');
        Route::get('{resource}', [SettingsController::class, 'index'])->name('resources.index');
        Route::post('{resource}', [SettingsController::class, 'save'])->name('resources.store');
        Route::patch('{resource}/{id}', [SettingsController::class, 'save'])->whereUuid('id')->name('resources.update');
    });
});
