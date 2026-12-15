<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Support;

use Closure;
use SeoAudit\Core\Check\CheckInterface;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

/** Configurable check for tests. */
final class StubCheck implements CheckInterface
{
    public int $runs = 0;

    public function __construct(
        private readonly string $id,
        private readonly Group $group,
        private readonly int $weight = 1,
        private readonly Severity $severity = Severity::Ok,
        private readonly bool $statusDependent = false,
        private readonly ?Closure $action = null,
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function group(): Group
    {
        return $this->group;
    }

    public function weight(): int
    {
        return $this->weight;
    }

    public function statusDependent(CheckContext $c): bool
    {
        return $this->statusDependent;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $this->runs++;
        if ($this->action !== null) {
            ($this->action)();
        }
        return [new Finding($this->id, $this->severity, 'stub_' . $this->severity->value)];
    }
}
