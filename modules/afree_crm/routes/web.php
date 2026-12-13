<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Crm\Http\Controllers\LeadController;
use Afree\Crm\Http\Controllers\LeadConversionController;
use Afree\Crm\Security\EnsureCrmActive;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', RequireActiveOrganization::class, EnsureCrmActive::class])
    ->prefix('espace/afree_crm/prospects')
    ->name('crm.leads.')
    ->group(function (): void {
        Route::get('/', [LeadController::class, 'index'])->name('index');
        Route::get('/nouveau', [LeadController::class, 'create'])->name('create');
        Route::post('/', [LeadController::class, 'store'])->middleware('throttle:30,1')->name('store');
        Route::get('/{lead}', [LeadController::class, 'show'])->whereUuid('lead')->name('show');
        Route::get('/{lead}/modifier', [LeadController::class, 'edit'])->whereUuid('lead')->name('edit');
        Route::patch('/{lead}', [LeadController::class, 'update'])->whereUuid('lead')->middleware('throttle:30,1')->name('update');
        Route::get('/{lead}/conversion', [LeadConversionController::class, 'create'])->whereUuid('lead')->name('conversion');
        Route::post('/{lead}/conversion', [LeadConversionController::class, 'store'])->whereUuid('lead')->middleware('throttle:30,1')->name('convert');
    });
