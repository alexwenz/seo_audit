<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\PageRef;

final class PageRefTest extends TestCase
{
    public function testKeyIncludesProfile(): void
    {
        $this->assertSame('url:3:7:1', (new PageRef(PageRef::TYPE_URL, 7, 1, '', 3))->key());
        $this->assertSame('article:0:7:1', (new PageRef(PageRef::TYPE_ARTICLE, 7, 1, 'Name'))->key());
        $this->assertNotSame(
            (new PageRef(PageRef::TYPE_URL, 7, 1, '', 3))->key(),
            (new PageRef(PageRef::TYPE_URL, 7, 1, '', 4))->key(),
        );
    }
}
