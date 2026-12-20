<?php

namespace Tests\Feature;

use App\Support\Proxies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_send_security_headers(): void
    {
        foreach (['/me/sign-in', '/admin/login', '/kiosk/pair'] as $url) {
            $response = $this->get($url)->assertOk();
            $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
            $this->assertStringContainsString("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy'));
            $response->assertHeaderMissing('Strict-Transport-Security');
        }
    }

    public function test_hsts_over_https(): void
    {
        $this->get('https://localhost/me/sign-in')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    private function clientIp(string $remoteAddr): string
    {
        $request = Request::create('/', server: [
            'REMOTE_ADDR' => $remoteAddr,
            'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
        ]);
        (new TrustProxies)->handle($request, fn () => response(''));

        return $request->ip();
    }

    public function test_forwarded_ip_is_trusted_only_from_docker_networks(): void
    {
        TrustProxies::at(Proxies::DEFAULT);

        // Home Assistant's NGINX proxy / Cloudflared apps, Docker bridge, localhost.
        $this->assertSame('203.0.113.9', $this->clientIp('172.30.33.5'));
        $this->assertSame('203.0.113.9', $this->clientIp('172.18.0.3'));
        $this->assertSame('203.0.113.9', $this->clientIp('127.0.0.1'));

        // A device on the LAN or the internet connecting directly can't fake it.
        $this->assertSame('192.168.1.50', $this->clientIp('192.168.1.50'));
        $this->assertSame('198.51.100.7', $this->clientIp('198.51.100.7'));

        TrustProxies::flushState();
    }

    public function test_session_cookie_is_secure_when_app_url_is_https(): void
    {
        $keys = ['APP_URL', 'SESSION_SECURE_COOKIE'];
        $saved = [];
        foreach ($keys as $key) {
            $saved[$key] = [$_SERVER[$key] ?? null, $_ENV[$key] ?? null, getenv($key)];
        }
        $set = function (string $key, ?string $value) {
            if ($value === null) {
                unset($_SERVER[$key], $_ENV[$key]);
                putenv($key);
            } else {
                $_SERVER[$key] = $_ENV[$key] = $value;
                putenv("{$key}={$value}");
            }
        };

        try {
            // Not set explicitly: follows APP_URL.
            $set('SESSION_SECURE_COOKIE', null);
            $set('APP_URL', 'https://checkin.example.org');
            $this->assertTrue((require config_path('session.php'))['secure']);
            $set('APP_URL', 'http://localhost');
            $this->assertFalse((require config_path('session.php'))['secure']);
        } finally {
            foreach ($saved as $key => [$server, $env, $put]) {
                $server === null ? $set($key, null) : $set($key, $server);
                if ($env !== null) {
                    $_ENV[$key] = $env;
                }
                if ($put !== false) {
                    putenv("{$key}={$put}");
                }
            }
        }
    }

    public function test_pairing_page_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->flushSession();
            $this->get('/kiosk/pair')->assertOk();
        }

        $this->flushSession();
        $this->get('/kiosk/pair')->assertTooManyRequests();
        $this->assertDatabaseCount('kiosk_pairings', 10);
    }
}
