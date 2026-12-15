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
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $group = Group::tryFrom((string) ($data['group'] ?? '')) ?? Group::Content;
        $worst = Severity::tryFrom((string) ($data['worst'] ?? '')) ?? Severity::Na;
        $known = isset($data['worst']) && Severity::tryFrom((string) $data['worst']) !== null;

        return new self(
            (string) ($data['checkId'] ?? ''),
            $group,
            $known ? (int) ($data['weight'] ?? 0) : 0,
            $worst,
            $known ? (int) ($data['impact'] ?? 0) : 0,
            $known ? (float) ($data['share'] ?? 0.0) : 0.0,
        );
    }
}
