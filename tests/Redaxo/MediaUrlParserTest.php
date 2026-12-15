<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SeoAudit\Redaxo\MediaUrlParser;

final class MediaUrlParserTest extends TestCase
{
    /** @return iterable<string, array{string, ?string}> */
    public static function cases(): iterable
    {
        yield 'media root' => ['/media/a.jpg', 'a.jpg'];
        yield 'media type with buster' => ['/media/full_M/a.jpg?buster=1', 'a.jpg'];
        yield 'index.php media manager' => ['index.php?rex_media_type=x&rex_media_file=a%20b.png', 'a b.png'];
        yield 'absolute own host' => ['https://my-site.local/media/a.jpg', 'a.jpg'];
        yield 'protocol relative own host' => ['//my-site.local/media/typ/a.jpg', 'a.jpg'];
        yield 'absolute own host index.php' => ['https://my-site.local/index.php?rex_media_type=x&rex_media_file=a.png', 'a.png'];
        yield 'host case-insensitive' => ['https://My-Site.LOCAL/media/a.jpg', 'a.jpg'];
        yield 'encoded path' => ['/media/typ/a%20b.jpg', 'a b.jpg'];
        yield 'subdirectory media' => ['/sub/media/a.jpg', 'a.jpg'];
        yield 'subdirectory media type' => ['/sub/media/full_M/a.jpg?buster=1', 'a.jpg'];
        yield 'theme assets media' => ['/theme/public/assets/media/x.svg', null];
        yield 'assets media' => ['/assets/media/x.png', null];
        yield 'theme media' => ['/theme/media/x.svg', null];
        yield 'foreign host' => ['https://example.org/media/a.jpg', null];
        yield 'theme asset' => ['/theme/x.svg', null];
        yield 'too deep' => ['/media/a/b/c.jpg', null];
        yield 'media folder only' => ['/media/', null];
        yield 'data uri' => ['data:image/png;base64,AAAA', null];
        yield 'empty' => ['', null];
        yield 'traversal in param' => ['index.php?rex_media_file=../x.php', null];
    }

    #[DataProvider('cases')]
    public function testFileName(string $src, ?string $expected): void
    {
        $parser = new MediaUrlParser(['my-site.local']);
        $this->assertSame($expected, $parser->fileName($src));
    }
}
