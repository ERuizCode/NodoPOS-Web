<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AboutTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('about'))->assertRedirect(route('login'));
    }

    public function test_authenticated_user_sees_the_about_page_with_the_version(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('about'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('About')
                ->where('version', config('app.version')));
    }

    public function test_login_page_renders(): void
    {
        $this->get(route('login'))->assertOk();
    }
}
