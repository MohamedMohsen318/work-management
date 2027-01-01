<?php

namespace Tests\Feature;

use Tests\TestCase;

class HomeRedirectTest extends TestCase
{
    public function test_the_root_redirects_to_home(): void
    {
        $this->get('/')->assertRedirect('/home');
    }
}
