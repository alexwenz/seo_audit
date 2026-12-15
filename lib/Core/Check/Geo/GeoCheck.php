<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Geo;

use SeoAudit\Core\Check\AbstractCheck;
use SeoAudit\Core\Group;

/** Basis der GEO-Prüfungen (Auffindbarkeit für KI-Suchen). */
abstract class GeoCheck extends AbstractCheck
{
    public function group(): Group
    {
        return Group::Geo;
    }
}
