<?php

namespace Tests\Feature;

use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    public function test_the_terms_and_privacy_pages_are_public(): void
    {
        $this->get('/terms')
            ->assertOk();

        $this->get('/privacy')
            ->assertOk();
    }
}
