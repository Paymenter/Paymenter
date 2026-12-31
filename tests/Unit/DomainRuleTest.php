<?php

namespace Tests\Unit;

use App\Rules\Domain;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DomainRuleTest extends TestCase
{
    public static function validDomains(): array
    {
        return [['example.com'], ['sub.example.co.uk'], ['my-site.example.org'], ['example.com.'], ['xn--fsq.xn--fiqs8s'], ['例子.中国'], ['münchen.de'], ['123.example.com']];
    }

    public static function invalidDomains(): array
    {
        return [
            ['example'], ['-example.com'], ['example-.com'], ['exa mple.com'], ['example.com;id'], ["example.com\nfoo"], ['<script>.com'],
            ['ex"ample.com'], ['example.com/path'], ['http://example.com'], ['user@example.com'], ['127.0.0.1'], ['example.123'], [str_repeat('a', 64) . '.com'],
        ];
    }

    #[DataProvider('validDomains')]
    public function test_accepts_valid_domains(string $domain): void
    {
        $this->assertTrue(Validator::make(['domain' => $domain], ['domain' => [new Domain]])->passes());
    }

    #[DataProvider('invalidDomains')]
    public function test_rejects_invalid_domains(string $domain): void
    {
        $this->assertFalse(Validator::make(['domain' => $domain], ['domain' => [new Domain]])->passes());
    }
}
