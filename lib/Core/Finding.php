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
        /**
         * Überschriftengerüst (Ebene, gekürzter Text, Sprung-Markierung), z. B. beim Befund „Ebene übersprungen“.
         *
         * @var ?list<array{level: int, text: string, jump: bool}>
         */
        public ?array $outline = null,
        /**
         * Schlüssel (PageRef::key()) anderer Seiten, um die es geht, z. B. bei doppelten Titeln; höchstens OtherPages::LIMIT.
         *
         * @var ?list<string>
         */
        public ?array $pages = null,
    ) {
    }

    /** @return array{checkId: string, severity: string, messageKey: string, params: array<string, scalar|null>, locator: ?string, fixTarget: ?string, context: ?string, slice: ?int, draft: ?string, outline: ?list<array{level: int, text: string, jump: bool}>, pages: ?list<string>} */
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
            'pages' => $this->pages,
        ];
    }

    /**
     * Liest einen gespeicherten Befund. Angaben mit unpassendem Typ fallen weg.
     *
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $params = [];
        foreach (is_array($data['params'] ?? null) ? $data['params'] : [] as $name => $value) {
            if ($value === null || is_scalar($value)) {
                $params[(string) $name] = $value;
            }
        }

        return new self(
            checkId: Value::string($data['checkId'] ?? null),
            severity: Severity::from(Value::string($data['severity'] ?? null)),
            messageKey: Value::string($data['messageKey'] ?? null),
            params: $params,
            locator: Value::stringOrNull($data['locator'] ?? null),
            fixTarget: Value::stringOrNull($data['fixTarget'] ?? null),
            context: Value::stringOrNull($data['context'] ?? null),
            slice: isset($data['slice']) ? Value::int($data['slice']) : null,
            draft: Value::stringOrNull($data['draft'] ?? null),
            outline: isset($data['outline']) && is_array($data['outline']) ? self::outline($data['outline']) : null,
            pages: isset($data['pages']) && is_array($data['pages']) ? array_values(array_filter($data['pages'], is_string(...))) : null,
        );
    }

    /**
     * @param array<mixed> $rows
     * @return list<array{level: int, text: string, jump: bool}>
     */
    private static function outline(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $out[] = ['level' => Value::int($row['level'] ?? 1), 'text' => Value::string($row['text'] ?? null), 'jump' => (bool) ($row['jump'] ?? false)];
            }
        }

        return $out;
    }
}
