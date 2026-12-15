<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Severity;

final class SeverityTest extends TestCase
{
    public function testWorst(): void
    {
        $this->assertSame(Severity::Warning, Severity::worst(Severity::Ok, Severity::Warning, Severity::Info));
        $this->assertSame(Severity::Info, Severity::worst(Severity::Na, Severity::Info));
        $this->assertSame(Severity::Blocker, Severity::worst(Severity::Error, Severity::Blocker));
    }
}
