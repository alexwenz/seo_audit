<?php

declare(strict_types=1);

namespace SeoAudit\Core\Html;

use DOMElement;

final readonly class MainArea
{
    /**
     * @param bool $isMain        Bereich ist ein main-Element
     * @param bool $usedFallback  weder main noch Selektor trafen, es wurde body genommen
     */
    public function __construct(
        public DOMElement $element,
        public bool $isMain,
        public bool $usedFallback,
    ) {
    }
}
