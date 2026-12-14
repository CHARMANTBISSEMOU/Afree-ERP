<?php
namespace Tests\Feature;
use Tests\TestCase;
class ExampleTest extends TestCase
{
    public function test_application_home_redirects_to_login(): void
    {
        $this->get('/')->assertRedirect('/connexion');
    }
}
