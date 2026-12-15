<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use PHPUnit\Framework\TestCase;
use SeoAudit\Redaxo\RedirectReason;

final class RedirectReasonTest extends TestCase
{
    public function testTarget(): void
    {
        self::assertSame('/kontakt/formular/', RedirectReason::target('seo_audit_redirect /kontakt/formular/'));
        self::assertSame('https://x.test/a b', RedirectReason::target('seo_audit_redirect https://x.test/a b'));
    }

    public function testNoTarget(): void
    {
        self::assertNull(RedirectReason::target('seo_audit_redirect'));
        self::assertNull(RedirectReason::target('seo_audit_redirect   '));
        self::assertNull(RedirectReason::target(null));
        self::assertNull(RedirectReason::target(''));
    }

    public function testWrongPrefix(): void
    {
        self::assertNull(RedirectReason::target('seo_audit_unreachable_http 500'));
    }
}
