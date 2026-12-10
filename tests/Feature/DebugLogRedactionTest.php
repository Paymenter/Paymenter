<?php

namespace Tests\Feature;

use App\Models\DebugLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DebugLogRedactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_credentials_are_hidden_in_the_http_debug_log(): void
    {
        config(['settings.debug' => true]);

        Http::fake([
            'panel.test/api*' => Http::response([
                'data' => ['id' => 7, 'token' => 'nested-response-secret', 'login_url' => 'https://panel.test/login?token=link-secret&lang=en'],
            ], 200, ['Set-Cookie' => 'session=cookie-secret']),
            'panel.test/redirect' => Http::response('', 302, ['Location' => 'https://panel.test/sso?token=redirect-secret']),
        ]);

        Http::withHeaders(['X-Api-Key' => 'header-secret'])->post('https://panel.test/api?act=adduser&adminapikey=query-key&adminapipass=query-pass', [
            'user' => ['email' => 'user@example.com', 'password' => 'nested-payload-secret'],
            'refreshToken' => 'camel-case-secret',
        ]);
        Http::withOptions(['allow_redirects' => false])->get('https://panel.test/redirect');

        $logged = DebugLog::where('type', 'http')->get()->map(fn (DebugLog $log) => json_encode($log->context))->implode("\n");

        foreach (['nested-response-secret', 'link-secret', 'cookie-secret', 'redirect-secret', 'header-secret', 'query-key', 'query-pass', 'nested-payload-secret', 'camel-case-secret'] as $secret) {
            $this->assertStringNotContainsString($secret, $logged);
        }

        // Everything else stays readable
        $this->assertStringContainsString('user@example.com', $logged);
        $this->assertStringContainsString('act=adduser', $logged);
        $this->assertStringContainsString('lang=en', $logged);
    }
}
