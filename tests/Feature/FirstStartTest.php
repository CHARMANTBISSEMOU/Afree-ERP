<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class FirstStartTest extends TestCase
{
    use RefreshDatabase;

    public function test_fresh_database_accepts_one_admin_and_then_shows_normal_login(): void
    {
        $this->get('/connexion')->assertRedirect('/premier-demarrage');
        $this->get('/premier-demarrage')->assertOk()->assertSee('Créer mon compte administrateur');
        $data = ['workspace'=>'papeterie', 'name'=>'Admin de vérification', 'email'=>'premier@example.test',
            'password'=>'mot-de-passe-fictif-97', 'password_confirmation'=>'mot-de-passe-fictif-97'];
        $this->post('/premier-demarrage', [...$data, 'password_confirmation'=>'incorrect'])
            ->assertSessionHasErrors('password');
        $this->assertDatabaseCount('base_users', 0);
        $this->post('/premier-demarrage', $data)->assertRedirect('/accueil');
        $this->assertAuthenticated();
        $user = User::whereEmail('premier@example.test')->firstOrFail();
        $this->assertTrue(Hash::check($data['password'], $user->password));
        $this->get('/accueil')->assertOk();
        $this->get('/parametres/administration/roles')->assertOk();
        $this->get('/modules')->assertOk();
        $this->post('/deconnexion')->assertRedirect('/connexion');
        $this->get('/connexion')->assertOk()->assertSee('Se connecter');
        $this->get('/premier-demarrage')->assertNotFound();
        $this->post('/premier-demarrage', [...$data, 'email'=>'deuxieme@example.test'])->assertNotFound();
        $this->assertDatabaseCount('base_users', 1);
        $this->assertDatabaseCount('base_organizations', 1);
    }

    public function test_invalid_first_start_explains_what_to_correct(): void
    {
        $this->from('/premier-demarrage')->post('/premier-demarrage', [
            'workspace' => 'Ma Papeterie',
            'name' => '',
            'email' => 'adresse-invalide',
            'password' => 'court',
            'password_confirmation' => 'different',
        ])->assertRedirect('/premier-demarrage')->assertSessionHasErrors([
            'workspace' => 'L’identifiant de l’entreprise doit contenir de 2 à 61 caractères, commencer par une lettre minuscule et ne contenir que des lettres minuscules, des chiffres ou des tirets. Exemple : papeterie-centre.',
            'name' => 'Saisissez votre nom.',
            'email' => 'Saisissez une adresse e-mail valide, par exemple nom@exemple.com.',
            'password' => 'Le mot de passe doit contenir au moins 12 caractères.',
        ]);

        $this->get('/premier-demarrage')->assertOk()
            ->assertSee('Exemple : papeterie-centre.')
            ->assertDontSee('validation.regex');
        $this->assertDatabaseCount('base_users', 0);
    }

    public function test_remote_requests_cannot_create_the_first_admin(): void
    {
        $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.15']);
        $this->get('/connexion')->assertOk()->assertSee('Se connecter');
        $this->get('/premier-demarrage')->assertNotFound();
        $this->post('/premier-demarrage', [])->assertNotFound();
        $this->assertDatabaseCount('base_users', 0);
    }
}
