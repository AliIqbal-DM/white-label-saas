<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_guests_are_sent_toward_the_central_dashboard(): void
    {
        $this->get('/')->assertRedirect(route('central.dashboard'));
    }
}
