<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Where a signed-in member's browser connects for live features (window.HL_LIVE in layout.antlers.html, read by
 * public/js/live.js): the configured Reverb address, or, when REVERB_BROWSER_HOST is set but empty, the address the
 * page came from (the test site opened on a phone over Wi-Fi, README.md "Testing on a phone").
 */
class LiveAddressTest extends TestCase
{
    use RefreshDatabase;

    private function page(): string
    {
        $user = User::create(['name' => 'Ntxawg Vaj', 'email' => uniqid().'@example.com', 'password' => 'secret-pass']);

        return $this->actingAs($user)->get('/lo/account/saved')->assertOk()->getContent();
    }

    public function test_the_page_gives_the_configured_address(): void
    {
        config(['broadcasting.connections.reverb.browser' => ['host' => 'daimavhlub.example', 'port' => 443, 'scheme' => 'https']]);

        $html = $this->page();

        $this->assertStringContainsString('host: "daimavhlub.example",', $html);
        $this->assertStringContainsString('port: "443",', $html);
        $this->assertStringContainsString('scheme: "https",', $html);
    }

    public function test_an_empty_host_leaves_the_address_to_the_page(): void
    {
        config(['broadcasting.connections.reverb.browser' => ['host' => '', 'port' => '', 'scheme' => 'https']]);

        $html = $this->page();

        // live.js then takes the page's own host, port and https, whatever port is written here.
        $this->assertStringContainsString('host: "",', $html);
        $this->assertMatchesRegularExpression('/port: "\d*",/', $html);
    }
}
