<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Text;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Text\LanguageTag;

final class LanguageTagTest extends TestCase
{
    #[TestWith(['de', 'de'])]
    #[TestWith(['de-AT', 'de'])]
    #[TestWith(['pt_BR', 'pt'])]
    #[TestWith([' EN-us ', 'en'])]
    #[TestWith(['zh-Hant-TW', 'zh'])]
    #[TestWith(['x-default', 'x'])]
    #[TestWith(['', ''])]
    public function testPrimary(string $tag, string $expected): void
    {
        self::assertSame($expected, LanguageTag::primary($tag));
    }
}
