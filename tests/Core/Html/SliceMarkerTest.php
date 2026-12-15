<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Html;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Html\SliceMarker;

final class SliceMarkerTest extends TestCase
{
    public function testRoundTrip(): void
    {
        self::assertSame('<!--seo-audit:slice:42-->', SliceMarker::start(42));
        self::assertSame('<!--/seo-audit:slice:42-->', SliceMarker::end(42));
        self::assertSame(['slice' => 42, 'end' => false], SliceMarker::parse('seo-audit:slice:42'));
        self::assertSame(['slice' => 42, 'end' => true], SliceMarker::parse('/seo-audit:slice:42'));
        self::assertNull(SliceMarker::parse(' Kommentar '));
        self::assertNull(SliceMarker::parse('seo-audit:slice:abc'));
        self::assertNull(SliceMarker::parse('seo-audit:slice:0'));
    }
}
