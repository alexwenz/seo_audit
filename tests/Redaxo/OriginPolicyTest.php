<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SeoAudit\Redaxo\OriginPolicy;

final class OriginPolicyTest extends TestCase
{
    private const LIST = ['https://my-site.local', 'http://127.0.0.1:8080', 'https://preview.example.test/'];

    /** @return iterable<string, array{string, ?string}> */
    public static function normalizeCases(): iterable
    {
        yield 'plain' => ['https://my-site.local', 'https://my-site.local'];
        yield 'path and query dropped' => ['https://my-site.local/a/b?c=1#d', 'https://my-site.local'];
        yield 'case' => ['HTTPS://My-Site.LOCAL', 'https://my-site.local'];
        yield 'default port https' => ['https://my-site.local:443/', 'https://my-site.local'];
        yield 'default port http' => ['http://my-site.local:80', 'http://my-site.local'];
        yield 'other port kept' => ['http://127.0.0.1:8080/x', 'http://127.0.0.1:8080'];
        yield 'https on 80 keeps port' => ['https://my-site.local:80', 'https://my-site.local:80'];
        yield 'userinfo' => ['https://a@evil.tld', null];
        yield 'userinfo with password' => ['https://a:b@my-site.local', null];
        yield 'no scheme' => ['my-site.local', null];
        yield 'protocol relative' => ['//my-site.local', null];
        yield 'ftp' => ['ftp://my-site.local', null];
        yield 'empty' => ['', null];
    }

    #[DataProvider('normalizeCases')]
    public function testNormalize(string $url, ?string $expected): void
    {
        $this->assertSame($expected, OriginPolicy::normalize($url));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function allowedCases(): iterable
    {
        yield 'exact' => ['https://my-site.local', true];
        yield 'case' => ['https://MY-site.local', true];
        yield 'default port' => ['https://my-site.local:443', true];
        yield 'list entry with path' => ['https://preview.example.test', true];
        yield 'foreign host' => ['https://evil.tld', false];
        yield 'own host other scheme' => ['http://my-site.local', false];
        yield 'own host other port' => ['https://my-site.local:8443', false];
        yield 'ip with port listed' => ['http://127.0.0.1:8080', true];
        yield 'ip without port' => ['http://127.0.0.1', false];
        yield 'userinfo prefix' => ['https://my-site.local@evil.tld', false];
        yield 'userinfo own host' => ['https://a@my-site.local', false];
        yield 'suffix trick' => ['https://my-site.local.evil.tld', false];
        yield 'empty' => ['', false];
    }

    #[DataProvider('allowedCases')]
    public function testIsAllowed(string $origin, bool $expected): void
    {
        $this->assertSame($expected, OriginPolicy::isAllowed($origin, self::LIST));
    }

    public function testPreferHttpsOnlyForTheSameHost(): void
    {
        $https = ['https://www.example.org', 'https://my-site.local:8443'];
        $this->assertSame('https://www.example.org', OriginPolicy::preferHttps('http://www.example.org', $https));
        $this->assertSame('https://my-site.local:8443', OriginPolicy::preferHttps('http://my-site.local:8443', $https));
        // Anderer Host, andere Subdomain, anderer Port: keine Umleitung auf eine fremde Adresse.
        foreach (['http://my-site.local', 'http://example.org', 'http://www.example.org:8080', 'https://other.example'] as $origin) {
            $this->assertSame($origin, OriginPolicy::preferHttps($origin, $https));
        }
        $this->assertSame('http://www.example.org', OriginPolicy::preferHttps('http://www.example.org', []));
    }

    public function testEmptyAllowlist(): void
    {
        $this->assertFalse(OriginPolicy::isAllowed('https://my-site.local', []));
    }
}
