<?php
use Afree\Base\Identity\SessionController;
use Afree\Base\Identity\FirstStartController;
use Afree\Base\Identity\ProfileController;
use Afree\Base\Identity\ProfilePhotoController;
use Afree\Base\Identity\InvitationController;
use Afree\Base\Identity\AdminSettingsController;
use Afree\Base\Modules\ModuleController;
use Afree\Base\Security\RequireActiveOrganization;
use Illuminate\Support\Facades\Route;
Route::get('/afree-install.js', static fn () => response()->file(public_path('afree-install.js'), [
    'Content-Type' => 'text/javascript; charset=UTF-8',
    'Cache-Control' => 'no-cache',
    'X-Content-Type-Options' => 'nosniff',
]));
Route::get('/', fn () => redirect()->route(auth()->check() ? 'afree.home' : 'login'))->name('afree.index');
Route::middleware('guest')->group(function (): void {

    Route::get('/inscription/{token}',[InvitationController::class,'show'])->where('token','[a-f0-9]{64}')->name('afree.invitation.show');
    Route::post('/inscription/{token}/verifier',[InvitationController::class,'verify'])->where('token','[a-f0-9]{64}')->middleware('throttle:15,1')->name('afree.invitation.verify');
    Route::post('/inscription/{token}',[InvitationController::class,'register'])->where('token','[a-f0-9]{64}')->middleware('throttle:10,1')->name('afree.invitation.register');
    Route::get('/connexion', [FirstStartController::class,'login'])->name('login');
    Route::get('/premier-demarrage', [FirstStartController::class,'show'])->name('afree.first-start');
    Route::post('/premier-demarrage', [FirstStartController::class,'create'])->middleware('throttle:5,1')->name('afree.first-start.create');
    Route::post('/connexion', [SessionController::class,'login'])->middleware('throttle:10,1')->name('afree.login');
});
Route::middleware('auth')->group(function (): void {
    Route::middleware(RequireActiveOrganization::class)->group(function (): void {


        Route::get('/parametres/administration/communications',[AdminSettingsController::class,'channels'])->name('afree.admin.channels');
        Route::post('/parametres/administration/communications',[AdminSettingsController::class,'saveChannels'])->middleware('throttle:6,1')->name('afree.admin.channels.save');
        Route::post('/parametres/administration/communications/telegram',[\Afree\Base\Identity\TelegramSettingsController::class,'save'])->middleware('throttle:6,1')->name('afree.admin.telegram.save');
        Route::post('/parametres/administration/communications/telegram/connexion',[\Afree\Base\Identity\TelegramWebConnectionController::class,'connect'])->middleware('throttle:8,1,telegram-auth')->block(25,5)->name('afree.admin.telegram.connect');
        Route::get('/parametres/administration/roles',[AdminSettingsController::class,'roles'])->name('afree.admin.roles');
        Route::post('/parametres/administration/roles/{membership}',[AdminSettingsController::class,'updateRole'])->whereNumber('membership')->middleware('throttle:10,1')->name('afree.admin.roles.save');
        Route::get('/organisation/utilisateurs/inviter',[InvitationController::class,'index'])->name('afree.invite.index');
        Route::post('/organisation/utilisateurs/inviter',[InvitationController::class,'invite'])->middleware('throttle:10,1')->name('afree.invite.store');
        Route::get('/profil/recette/recommencer',[\Afree\Base\Identity\ResetLocalRecipe::class,'show'])->name('afree.local-recipe.confirm');
        Route::post('/profil/recette/recommencer',[\Afree\Base\Identity\ResetLocalRecipe::class,'reset'])->middleware('throttle:3,1')->name('afree.local-recipe.reset');
        Route::get('/profil/photo',[ProfilePhotoController::class,'show'])->name('afree.profile.photo');
        Route::post('/profil/photo',[ProfilePhotoController::class,'store'])->middleware('throttle:10,1')->name('afree.profile.photo.store');
        Route::delete('/profil/photo',[ProfilePhotoController::class,'remove'])->middleware('throttle:10,1')->name('afree.profile.photo.remove');
        Route::get('/profil/adresse-email',[ProfileController::class,'email'])->name('afree.profile.email');
        Route::post('/profil/adresse-email',[ProfileController::class,'save'])->middleware('throttle:6,1')->name('afree.profile.email.save');
        Route::get('/profil/parametres',[ProfileController::class,'settings'])->name('afree.profile.settings');
        Route::post('/profil/parametres',[ProfileController::class,'save'])->middleware('throttle:10,1')->name('afree.profile.save');
    });
    Route::post('/deconnexion', [SessionController::class,'logout'])->name('afree.logout');
    Route::get('/accueil',[ModuleController::class,'home'])->middleware(RequireActiveOrganization::class.':afree.home.read')->name('afree.home');
    Route::middleware(RequireActiveOrganization::class.':afree.modules.manage')->group(function (): void {
        Route::get('/modules',[ModuleController::class,'index'])->name('afree.modules.index');
        Route::get('/modules/installees',[ModuleController::class,'installed'])->name('afree.modules.installed');
        Route::get('/modules/{module}',[ModuleController::class,'details'])->where('module','afree_[a-z0-9_]+')->name('afree.modules.details');
        Route::post('/modules/{module}/installer',[ModuleController::class,'install'])->where('module','afree_[a-z0-9_]+')->name('afree.modules.install');
        Route::get('/modules/{module}/prete',[ModuleController::class,'ready'])->where('module','afree_[a-z0-9_]+')->name('afree.modules.ready');
        Route::get('/modules/{module}/desinstaller',[ModuleController::class,'removal'])->where('module','afree_[a-z0-9_]+')->name('afree.modules.removal');
        Route::post('/modules/{module}/desinstaller',[ModuleController::class,'remove'])->where('module','afree_[a-z0-9_]+')->name('afree.modules.remove');
    });
    Route::get('/espace/afree_billing/factures/exemple-pdf',[ModuleController::class,'invoicePdf'])
        ->middleware(RequireActiveOrganization::class)->name('afree.invoice.pdf');
    Route::get('/espace/{module}/{tab?}',[ModuleController::class,'page'])
        ->where(['module'=>'afree_[a-z0-9_]+','tab'=>'[a-z0-9-]+'])
        ->middleware(RequireActiveOrganization::class)->name('afree.module.page');
});
