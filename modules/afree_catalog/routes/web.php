<?php
use Afree\Base\Security\RequireActiveOrganization;
use Afree\Catalog\CatalogAccess;
use Afree\Catalog\Http\Controllers\{CatalogController, CatalogCsvController, SettingsController, SpecialPricesController};
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', RequireActiveOrganization::class, CatalogAccess::class])->group(function () {
    Route::prefix('espace/afree_catalog')->name('catalog.')->group(function () {
        Route::get('produits', [CatalogController::class, 'index'])->defaults('section', 'products')->name('products.index');
        Route::get('services', [CatalogController::class, 'index'])->defaults('section', 'services')->name('services.index');
        foreach (['products' => 'produits', 'services' => 'services'] as $section => $path) {
            Route::get($path.'/exporter-csv', [CatalogCsvController::class, 'export'])->defaults('section', $section)->name($section.'.csv.export');
            Route::get($path.'/importer-csv', [CatalogCsvController::class, 'index'])->defaults('section', $section)->name($section.'.csv.index');
            Route::get($path.'/modele-csv', [CatalogCsvController::class, 'template'])->defaults('section', $section)->name($section.'.csv.template');
            Route::post($path.'/importer-csv', [CatalogCsvController::class, 'preview'])->defaults('section', $section)->name($section.'.csv.preview');
            Route::post($path.'/importer-csv/confirmer', [CatalogCsvController::class, 'confirm'])->defaults('section', $section)->name($section.'.csv.confirm');
        }
        Route::get('nouveau-produit', [CatalogController::class, 'form'])->name('products.create');
        Route::get('nouveau-service', [CatalogController::class, 'form'])->name('services.create');
        Route::post('produits', [CatalogController::class, 'save'])->name('products.store');
        Route::get('produits/{id}', [CatalogController::class, 'show'])->whereUuid('id')->name('products.show');
        Route::get('produits/{id}/image', [CatalogController::class, 'image'])->whereUuid('id')->name('products.image');
        Route::get('produits/{id}/modifier', [CatalogController::class, 'form'])->whereUuid('id')->name('products.edit');
        Route::patch('produits/{id}', [CatalogController::class, 'save'])->whereUuid('id')->name('products.update');
        Route::post('produits/{id}/archiver', [CatalogController::class, 'archive'])->whereUuid('id')->name('products.archive');
        Route::get('tarifs-speciaux', [SpecialPricesController::class, 'index'])->name('special-prices.index');
        Route::post('tarifs-speciaux', [SpecialPricesController::class, 'save'])->name('special-prices.store');
        Route::get('parametres', [SettingsController::class, 'index'])->name('settings.index');
        Route::post('parametres/{resource}', [SettingsController::class, 'save'])->name('settings.store');
        Route::patch('parametres/{resource}/{id}', [SettingsController::class, 'save'])->whereUuid('id')->name('settings.update');
    });
});
