<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SetLocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_gets_locale_from_accept_language()
    {
        $this->withHeader('Accept-Language', 'en')
            ->get(route('login'))
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'en'));
    }

    public function test_browser_language_falls_back_to_default()
    {
        foreach ([[null, 'es'], ['fr-FR', 'es'], ['en-US', 'en']] as [$header, $esperado]) {
            $this->flushSession();
            $this->withHeader('Accept-Language', $header ?? '')
                ->get(route('login'))
                ->assertInertia(fn (Assert $page) => $page->where('locale', $esperado));
        }
    }

    public function test_user_language_wins_over_accept_language()
    {
        $user = User::factory()->create(['idioma' => 'en']);

        $this->actingAs($user)
            ->withHeader('Accept-Language', 'es')
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'en'));
    }

    public function test_unsupported_language_is_rejected()
    {
        $this->post(route('idioma.update'), ['idioma' => 'fr'])
            ->assertSessionHasErrors('idioma');
    }

    public function test_language_is_saved_on_the_user()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('idioma.update'), ['idioma' => 'en'])
            ->assertSessionHasNoErrors();

        $this->assertSame('en', $user->fresh()->idioma);
    }
}
