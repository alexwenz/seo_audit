<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check;

use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\Severity;

/** Gemeinsame Basis: keine Statusabhängigkeit, Meldungsschlüssel `seo_audit_<id>_<fall>`. */
abstract class AbstractCheck implements CheckInterface
{
    public function statusDependent(CheckContext $c): bool
    {
        return false;
    }

    /**
     * @param array<string, scalar|null> $params
     * @param ?list<array{level: int, text: string, jump: bool}> $outline
     * @param ?list<string> $pages Schlüssel anderer Seiten, siehe OtherPages::keys()
     */
    protected function finding(Severity $severity, string $case, array $params = [], ?string $locator = null, ?string $fixTarget = null, ?string $context = null, ?int $slice = null, ?string $draft = null, ?array $outline = null, ?array $pages = null): Finding
    {
        $key = 'seo_audit_' . str_replace('.', '_', $this->id()) . '_' . $case;

        return new Finding($this->id(), $severity, $key, $params, $locator, $fixTarget, $context, $slice, $draft, $outline, $pages);
    }
}
