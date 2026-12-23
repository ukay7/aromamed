<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use DatabaseTruncation;

    public function test_the_site_opens_on_the_home_page_even_before_the_clinic_is_set_up(): void
    {
        $this->get('/')->assertOk()->assertSee('Online booking opens soon');
        $this->get('/book')->assertRedirect(url('/').'/#locations');
    }

    public function test_staff_and_clients_each_have_their_own_sign_in(): void
    {
        $this->get('/admin')->assertRedirect('/login');
        $this->get('/account')->assertRedirect('/account/login');
        $this->get('/login')->assertOk()->assertSee('Staff sign in')->assertSee('href="/account/login"', false);
        $this->get('/account/login')->assertOk()->assertSee('Sign in to see your visits and orders.');
    }
}
