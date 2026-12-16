<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\Setup;

/** Auswahl aus der Checkliste bzw. den Optionen von seo_audit:setup. */
final readonly class ApplyInput
{
    /**
     * @param ?list<int> $protected    geschützte Kategorien, [] = keine, null = nicht gefragt
     * @param list<int>  $roles        Rollen, die das Recht bekommen
     * @param ?string    $authPassword leer oder null ändert nichts
     * @param bool       $remember     false: nicht Gewähltes nur auslassen, nicht als Ablehnung merken
     */
    public function __construct(
        public bool $cron = false,
        public bool $import = false,
        public ?array $protected = null,
        public array $roles = [],
        public ?string $authUser = null,
        public ?string $authPassword = null,
        public ?bool $sslSkip = null,
        public bool $remember = true,
    ) {
    }
}
