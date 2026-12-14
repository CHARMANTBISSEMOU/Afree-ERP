<?php

declare(strict_types=1);

namespace Tests\Feature;

use Afree\Base\Identity\ResetLocalRecipe;
use Illuminate\Http\Request;
use Tests\TestCase;

final class ResetLocalRecipeTest extends TestCase
{
    public function test_reset_routes_require_sign_in(): void
    {
        $this->get('/profil/recette/recommencer')->assertRedirect(route('login'));
        $this->post('/profil/recette/recommencer', ['confirmation' => 'RECOMMENCER'])->assertRedirect(route('login'));
    }

    public function test_reset_is_never_available_from_a_nonlocal_host(): void
    {
        $request = Request::create('https://erp.example.invalid/profil/recette/recommencer', 'POST', server: ['REMOTE_ADDR' => '203.0.113.9']);
        $this->assertFalse(app(ResetLocalRecipe::class)->allowed($request));
    }

    public function test_local_request_without_a_signed_in_user_cannot_reset(): void
    {
        $request = Request::create('http://127.0.0.1/profil/recette/recommencer', 'POST', server: ['REMOTE_ADDR' => '127.0.0.1']);
        $this->assertFalse(app(ResetLocalRecipe::class)->allowed($request));
    }
}
