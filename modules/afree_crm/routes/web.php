<?php

declare(strict_types=1);

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Crm\Http\Controllers\EmailSettingsController;
use Afree\Crm\Http\Controllers\FollowupController;
use Afree\Crm\Http\Controllers\LeadController;
use Afree\Crm\Http\Controllers\LeadConversionController;
use Afree\Crm\Http\Controllers\OpportunityController;
use Afree\Crm\Security\CrmGate;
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
        Route::patch('/{lead}/opposition-email', [LeadController::class, 'updateEmailOpposition'])
            ->middleware(RequireActiveOrganization::class.':crm.lead.update')
            ->whereUuid('lead')->name('email-opposition');
        Route::patch('/{lead}', [LeadController::class, 'update'])->whereUuid('lead')->middleware('throttle:30,1')->name('update');
        Route::get('/{lead}/conversion', [LeadConversionController::class, 'create'])->whereUuid('lead')->name('conversion');
        Route::post('/{lead}/conversion', [LeadConversionController::class, 'store'])->whereUuid('lead')->middleware('throttle:30,1')->name('convert');
    });

Route::middleware(['auth', RequireActiveOrganization::class, EnsureCrmActive::class])
    ->prefix('espace/afree_crm/opportunites')
    ->name('crm.opportunities.')
    ->group(function (): void {
        Route::get('/', [OpportunityController::class, 'index'])->name('index');
        Route::get('/nouvelle', [OpportunityController::class, 'create'])->name('create');
        Route::post('/', [OpportunityController::class, 'store'])->middleware('throttle:30,1')->name('store');
        Route::get('/{opportunity}', [OpportunityController::class, 'show'])->whereUuid('opportunity')->name('show');
        Route::get('/{opportunity}/modifier', [OpportunityController::class, 'edit'])->whereUuid('opportunity')->name('edit');
        Route::patch('/{opportunity}', [OpportunityController::class, 'update'])->whereUuid('opportunity')->middleware('throttle:30,1')->name('update');
        Route::post('/{opportunity}/activites', [OpportunityController::class, 'addActivity'])->whereUuid('opportunity')->middleware('throttle:30,1')->name('activities.store');
    });

Route::middleware(['auth', RequireActiveOrganization::class, EnsureCrmActive::class])
    ->prefix('espace/afree_crm')
    ->name('crm.followups.')
    ->group(function (): void {
        Route::get('/relances', [FollowupController::class, 'index'])->name('index');
        Route::get('/prospects/{lead}/relances/nouvelle', [FollowupController::class, 'create'])->whereUuid('lead')->name('create');
        Route::post('/prospects/{lead}/relances', [FollowupController::class, 'store'])->whereUuid('lead')->middleware('throttle:30,1')->name('store');
        Route::post('/relances/{followup}/annuler', [FollowupController::class, 'cancel'])->whereUuid('followup')->middleware('throttle:30,1')->name('cancel');
    });

Route::middleware([
    'auth',
    RequireActiveOrganization::class.':'.CrmGate::EMAIL_SETTINGS_MANAGE,
    EnsureCrmActive::class,
])->prefix('espace/afree_crm/parametres/email')->name('crm.settings.email.')->group(function (): void {
    Route::get('/', [EmailSettingsController::class, 'edit'])->name('edit');
    Route::put('/', [EmailSettingsController::class, 'update'])->middleware('throttle:30,1')->name('update');
});
