<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Support;

use SeoAudit\Core\CheckContext;
use SeoAudit\Core\LinkResolver;
use SeoAudit\Core\MediaResolver;
use SeoAudit\Core\SiteIndex;
use SeoAudit\Core\Thresholds;

/** Fluent builder for a CheckContext with sane defaults (online, German, no restrictions). */
final class ContextBuilder
{
    /** @var array<string, mixed> */
    private array $v;

    private function __construct()
    {
        $this->v = [
            'keyword' => null, 'synonyms' => [], 'language' => 'de',
            'offline' => false, 'restricted' => false, 'autoIndex' => false,
            'intentionalNoindex' => false, 'intentionalCanonical' => false,
            'inSitemap' => true, 'lengthExempt' => false,
            'expectedHreflangs' => [], 'clangCode' => 'de',
            'currentHost' => 'example.test', 'ownHosts' => ['example.test'],
            'mainSelector' => null, 'slug' => 'slug', 'isStartPage' => false,
            'pdfs' => null, 'projectKeywords' => [],
            'thresholds' => new Thresholds(),
            'site' => new InMemorySiteIndex(),
            'media' => new InMemoryMediaResolver(),
            'links' => new InMemoryLinkResolver(),
        ];
    }

    public static function create(): self
    {
        return new self();
    }

    /** Sets any CheckContext field by name. */
    public function with(string $field, mixed $value): self
    {
        assert(array_key_exists($field, $this->v), "unknown field $field");
        $c = clone $this;
        $c->v[$field] = $value;

        return $c;
    }

    public function site(SiteIndex $s): self
    {
        return $this->with('site', $s);
    }

    public function media(MediaResolver $m): self
    {
        return $this->with('media', $m);
    }

    public function links(LinkResolver $l): self
    {
        return $this->with('links', $l);
    }

    public function build(): CheckContext
    {
        return new CheckContext(...$this->v);
    }
}
