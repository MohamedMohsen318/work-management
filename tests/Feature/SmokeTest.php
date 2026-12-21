<?php

namespace Tests\Feature;

use Tests\TestCase;

class SmokeTest extends TestCase
{
    public function test_the_application_answers(): void
    {
        $this->get('/login')->assertOk();
    }
}
