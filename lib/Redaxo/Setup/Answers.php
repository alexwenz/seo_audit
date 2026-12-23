<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\Setup;

use rex;
use rex_config;
use rex_sql;
use SeoAudit\Core\Value;
use SeoAudit\Redaxo\Settings;

/**
 * Was die Einrichtung sich merkt: ob sie erledigt ist (setup_done), welche Punkte abgelehnt oder
 * stummgeschaltet sind (setup_ignored) und welche Fragen beantwortet sind (setup_answered).
 */
final class Answers
{
    /** Schlüssel für ignore(); cron_* steht für den Zustand aus Rules::cronState(). */
    public const IGNORABLE = ['cron_missing', 'cron_inactive', 'cron_failed', 'cron_overdue', 'server', 'import', 'protected'];

    /** Steht die Einrichtung noch aus? Ohne Schlüssel (Dateien getauscht, nicht neu installiert) entscheidet, ob schon geprüft wurde. */
    public static function pending(): bool
    {
        $done = rex_config::get('seo_audit', 'setup_done');
        if ($done !== null) {
            return Value::int($done) !== 1;
        }

        return rex_sql::factory()->getArray('SELECT 1 FROM ' . rex::getTable('seo_audit_page') . ' WHERE checked_at IS NOT NULL LIMIT 1') === [];
    }

    public static function finish(): void
    {
        rex_config::set('seo_audit', 'setup_done', 1);
    }

    public static function ignored(string $key): bool
    {
        return in_array($key, self::list('setup_ignored'), true);
    }

    public static function ignore(string $key): void
    {
        if (in_array($key, self::IGNORABLE, true)) {
            self::add('setup_ignored', $key);
        }
    }

    public static function unignore(string $key): void
    {
        rex_config::set('seo_audit', 'setup_ignored', array_values(array_diff(self::list('setup_ignored'), [$key])));
    }

    /** Eingetragene Kategorien gelten als Antwort auf die Frage nach geschützten Bereichen. */
    public static function answered(string $key): bool
    {
        return in_array($key, self::list('setup_answered'), true)
            || ($key === 'protected' && Settings::idList('restricted_categories') !== []);
    }

    public static function markAnswered(string $key): void
    {
        self::add('setup_answered', $key);
    }

    private static function add(string $config, string $key): void
    {
        rex_config::set('seo_audit', $config, array_values(array_unique([...self::list($config), $key])));
    }

    /** @return list<string> */
    private static function list(string $config): array
    {
        $value = rex_config::get('seo_audit', $config);

        return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
    }
}
