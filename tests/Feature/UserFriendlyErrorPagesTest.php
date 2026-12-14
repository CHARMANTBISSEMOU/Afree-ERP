<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class UserFriendlyErrorPagesTest extends TestCase
{
    public function test_html_errors_explain_what_to_do_without_exposing_details(): void
    {
        config(['app.debug' => false]);

        foreach ([
            403 => 'Vous n’avez pas accès à cette page.',
            404 => 'Cette page est introuvable ou n’est plus disponible.',
            500 => 'La page n’a pas pu être chargée.',
            503 => 'Cette page est temporairement indisponible.',
        ] as $status => $title) {
            $url = '/_test/afree-erreur/'.$status;
            Route::get($url, static fn () => abort($status, 'detail-technique-reserve'));

            $this->get($url)->assertStatus($status)->assertSee($title)
                ->assertSee('Retour à l’accueil')->assertDontSee('detail-technique-reserve');

            $this->getJson($url)->assertStatus($status)->assertHeader('Content-Type', 'application/json')
                ->assertDontSee('Retour à l’accueil');
        }
    }
}
