<?php

declare(strict_types=1);

namespace SeoAudit\Core;

/** Limits for the checks. Title and description widths are in pixels. */
final readonly class Thresholds
{
    public function __construct(
        public int $titleMinPx = 200,
        public int $titleMaxPx = 580,
        public int $descMinPx = 400,
        public int $descMaxPx = 920,
        public int $minWords = 300,
        public float $densityMin = 0.5,
        public float $densityMax = 3.0,
        public int $longSentenceWords = 20,
        public int $longSentenceSharePct = 25,
        public int $paragraphMaxWords = 150,
        public int $subheadingMaxWords = 300,
        public int $passiveSharePct = 15,
        public int $sectionMinWords = 40,
    ) {
    }
}
