<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_the_health_endpoint_answers_ok(): void
    {
        $response = $this->get('/up');

        $response->assertOk();
    }
}
