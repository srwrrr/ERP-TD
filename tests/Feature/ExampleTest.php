<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_a_successful_response()
    {
        $response = $this->get('/');

        // '/' sends signed-in users to the dashboard and guests on to the login page.
        $response->assertRedirect('/dashboard');
    }
}
