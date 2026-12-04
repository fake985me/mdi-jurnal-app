<?php

namespace Tests\Feature;

use Tests\TestCase;

class FrontendAssetsTest extends TestCase
{
    public function test_missing_build_asset_does_not_return_the_spa_document(): void
    {
        $this->get('/build/assets/missing-project-module.js')->assertNotFound()->assertDontSee('<div id="app">', false);
    }

    public function test_page_entry_is_not_cached_across_builds(): void
    {
        $response = $this->get('/dashboard/projects/1/installation')->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }
}
