<?php

declare(strict_types=1);

namespace SeoAudit\Core;

/** Gewicht und Hebel (Punktgewinn bei Behebung) einer Prüfung. */
final readonly class CheckImpact
{
    public function __construct(
        public string $checkId,
        public Group $group,
        public int $weight,
        public Severity $worst,
        public int $impact,
        public float $share,
    ) {
    }

    /** @return array{checkId: string, group: string, weight: int, worst: string, impact: int, share: float} */
    public function toArray(): array
    {
        return [
            'checkId' => $this->checkId,
            'group' => $this->group->value,
            'weight' => $this->weight,
            'worst' => $this->worst->value,
            'impact' => $this->impact,
            'share' => $this->share,
        ];
    }

    /**
     * Fehlt `worst` oder ist es ungültig, sind Gewicht, Hebel und Anteil 0 und worst ist Na
     * (keine Pille). Fehlt `group`, gilt Content.
     *
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $worst = Severity::tryFrom(Value::string($data['worst'] ?? null));
        $known = $worst !== null;

        return new self(
            Value::string($data['checkId'] ?? null),
            Group::tryFrom(Value::string($data['group'] ?? null)) ?? Group::Content,
            $known ? Value::int($data['weight'] ?? null) : 0,
            $worst ?? Severity::Na,
            $known ? Value::int($data['impact'] ?? null) : 0,
            $known ? Value::float($data['share'] ?? null) : 0.0,
        );
    }
}
