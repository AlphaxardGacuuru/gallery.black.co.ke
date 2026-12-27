<?php

namespace Tests\Feature;

use Tests\TestCase;

class PwaTest extends TestCase
{
    public function test_home_page_includes_pwa_metadata(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk();

        // The tags' attributes may be on separate lines.
        $html = preg_replace('/\s+/', ' ', $response->getContent());

        $this->assertStringContainsString('rel="manifest" href="/manifest.webmanifest"', $html);
        $this->assertStringContainsString('name="theme-color" content="#000000"', $html);
        $this->assertStringContainsString('name="mobile-web-app-capable" content="yes"', $html);
    }

    public function test_pwa_files_exist(): void
    {
        $this->assertFileExists(public_path('manifest.webmanifest'));
        // The build makes public/sw.js from this; it isn't committed.
        $this->assertFileExists(resource_path('js/sw.ts'));
        $this->assertFileExists(public_path('android-chrome-192x192.png'));
        $this->assertFileExists(public_path('android-chrome-512x512.png'));
    }
}
