<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\KeywordMentions;
use SeoAudit\Core\ProjectKeyword;
use SeoAudit\Core\Text\KeywordMatcher;

final class KeywordMentionsTest extends TestCase
{
    public function testFindsMentionsByIdAndIgnoresMisses(): void
    {
        $keywords = [new ProjectKeyword(3, 'Eisen'), new ProjectKeyword(5, 'Preis'), new ProjectKeyword(7, 'Zyklus', ['Periode'])];
        $m = new KeywordMatcher('de');

        $this->assertSame([3], KeywordMentions::find('Bei Eisenmangel hilft eine Beratung.', $keywords, $m));
        $this->assertSame([], KeywordMentions::find('Das Reisebüro ist geöffnet.', $keywords, $m));
        $this->assertSame([7], KeywordMentions::find('Die Periode bleibt aus.', $keywords, $m));
        $this->assertSame([], KeywordMentions::find('Eisenmangel', [], $m));
    }
}
