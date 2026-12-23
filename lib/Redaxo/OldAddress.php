<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

/**
 * Bis 1.0.0-beta13 lagen Seiten und Aufgaben als Reiter auf der Übersicht. Adressen von damals (Lesezeichen,
 * Links in Mails) führen auf die heutigen Seiten und behalten ihre Filter. Rein, ohne REDAXO.
 */
final class OldAddress
{
    private const FILTERS = ['category', 'language', 'type', 'hide_offline'];

    /**
     * @param array<array-key, mixed> $get Parameter der Anfrage
     * @return array{page: string, params: array<string, string>}|null null: Die Anfrage meint die Übersicht
     */
    public static function target(array $get): ?array
    {
        $value = static fn (string $name): string => is_scalar($get[$name] ?? null) ? (string) $get[$name] : '';
        if ($value('start') !== '') {
            return null;
        }
        $tasks = $value('view') === 'tasks';
        $params = [];
        foreach ([...self::FILTERS, ...($tasks ? ['check', 'p'] : ['light', 'sort', 'dir', 'p'])] as $name) {
            if ($value($name) !== '') {
                $params[$name] = $value($name);
            }
        }
        if (!$tasks && !isset($params['light']) && $value('red') === '1') {
            $params['light'] = 'red';
        }

        return $tasks || $params !== [] ? ['page' => $tasks ? 'seo_audit/tasks' : 'seo_audit/pages', 'params' => $params] : null;
    }
}
