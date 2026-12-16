<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use PHPUnit\Framework\TestCase;
use SeoAudit\Redaxo\AuditTarget;

final class AuditTargetTest extends TestCase
{
    private const CURRENT = 'https://my-site.local';

    public function testOtherDomainIsFetchedFromOwnInstallation(): void
    {
        $t = AuditTarget::forDomain('www.other.example', 'https', null, self::CURRENT);

        $this->assertSame(self::CURRENT, $t->base);
        $this->assertSame('https://www.other.example', $t->domain);
    }

    public function testCurrentDomainNeedsNoHint(): void
    {
        $this->assertNull(AuditTarget::forDomain('my-site.local', 'https', null, self::CURRENT)->domain);
        // Ohne Schema in yrewrite gilt das des Abrufs.
        $this->assertNull(AuditTarget::forDomain('my-site.local', null, null, self::CURRENT)->domain);
        $this->assertSame('https://b.example', AuditTarget::forDomain('b.example', '', null, self::CURRENT)->domain);
    }

    public function testConfiguredAddressWins(): void
    {
        $t = AuditTarget::forDomain('www.other.example', 'https', 'https://other.local', self::CURRENT);

        $this->assertSame('https://other.local', $t->base);
        $this->assertSame('https://www.other.example', $t->domain);
        $this->assertNull(AuditTarget::forDomain('www.other.example', 'https', 'https://www.other.example', self::CURRENT)->domain);
    }

    public function testServerVars(): void
    {
        $this->assertSame([
            'HTTP_HOST' => 'www.other.example',
            'SERVER_NAME' => 'www.other.example',
            'SERVER_PORT' => '443',
            'REQUEST_SCHEME' => 'https',
            'HTTPS' => 'on',
        ], AuditTarget::serverVars('https://www.other.example', ['HTTP_HOST' => 'my-site.local']));
        $http = AuditTarget::serverVars('http://x.local:8080', []);
        $this->assertSame(['x.local:8080', '8080', 'off'], [$http['HTTP_HOST'], $http['SERVER_PORT'], $http['HTTPS']]);
        $this->assertSame([], AuditTarget::serverVars('kaputt', []));
    }

    public function testServerVarsReplaceProxyHeadersOnlyIfPresent(): void
    {
        $vars = AuditTarget::serverVars('https://b.example', ['HTTP_X_FORWARDED_HOST' => 'a.example', 'HTTP_X_FORWARDED_PROTO' => 'http']);

        $this->assertSame('b.example', $vars['HTTP_X_FORWARDED_HOST']);
        $this->assertSame('https', $vars['HTTP_X_FORWARDED_PROTO']);
    }
}
