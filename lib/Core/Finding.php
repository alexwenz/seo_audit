<?php

declare(strict_types=1);

namespace SeoAudit\Core;

/** One result of one check. Messages are looked up by key in lang/de_de.lang. */
final readonly class Finding
{
    /** @param array<string, scalar|null> $params */
    public function __construct(
        public string $checkId,
        public Severity $severity,
        public string $messageKey,
        public array $params = [],
        public ?string $locator = null,
        public ?string $fixTarget = null,
        /** Nächste sichtbare Überschrift vor der Fundstelle (Bild, Link), gekürzt. */
        public ?string $context = null,
        /** Slice-ID der Fundstelle (aus den Slice-Markierungen), falls bekannt. */
        public ?int $slice = null,
        /** Entwurf aus den eigenen Daten der Seite (Klartext), den die Redaktion übernehmen kann. */
        public ?string $draft = null,
        /** Überschriftengerüst (Ebene, gekürzter Text, Sprung-Markierung), z. B. beim Befund „Ebene übersprungen“. @var ?list<array{level: int, text: string, jump: bool}> */
        public ?array $outline = null,
    ) {
    }

    /** @return array{checkId: string, severity: string, messageKey: string, params: array<string, scalar|null>, locator: ?string, fixTarget: ?string, context: ?string, slice: ?int, draft: ?string, outline: ?list<array{level: int, text: string, jump: bool}>} */
    public function toArray(): array
    {
        return [
            'checkId' => $this->checkId,
            'severity' => $this->severity->value,
            'messageKey' => $this->messageKey,
            'params' => $this->params,
            'locator' => $this->locator,
            'fixTarget' => $this->fixTarget,
            'context' => $this->context,
            'slice' => $this->slice,
            'draft' => $this->draft,
            'outline' => $this->outline,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            checkId: (string) $data['checkId'],
            severity: Severity::from((string) $data['severity']),
            messageKey: (string) $data['messageKey'],
            params: $data['params'] ?? [],
            locator: $data['locator'] ?? null,
            fixTarget: $data['fixTarget'] ?? null,
            context: $data['context'] ?? null,
            slice: isset($data['slice']) ? (int) $data['slice'] : null,
            draft: isset($data['draft']) ? (string) $data['draft'] : null,
            outline: isset($data['outline']) && is_array($data['outline']) ? $data['outline'] : null,
        );
    }
}
