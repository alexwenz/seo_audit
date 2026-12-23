<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\Setup;

use rex;
use rex_addon;
use rex_cronjob_manager_sql;
use rex_file;
use rex_i18n;
use rex_log_file;
use rex_path;
use rex_sql;
use rex_string;
use SeoAudit\Core\Value;
use SeoAudit\Redaxo\AuditCronjob;

/** Der nächtliche Lauf als Eintrag im Addon cronjob. Außer available() nur mit verfügbarem Addon aufrufen. */
final class CronSetup
{
    private const INTERVAL = '{"minutes":[0],"hours":[3],"days":"all","weekdays":"all","months":"all"}';

    public static function available(): bool
    {
        return rex_addon::get('cronjob')->isAvailable();
    }

    /** @return array{id: int, name: string, status: int, nexttime: ?string}|null */
    public static function job(): ?array
    {
        $row = rex_sql::factory()->getArray(
            'SELECT id, name, status, nexttime FROM ' . rex::getTable('cronjob') . ' WHERE type = ? ORDER BY id LIMIT 1',
            [AuditCronjob::class],
        )[0] ?? null;

        return $row === null ? null : [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'status' => (int) $row['status'],
            'nexttime' => $row['nexttime'] !== null ? (string) $row['nexttime'] : null,
        ];
    }

    /** @return 'missing'|'inactive'|'failed'|'overdue'|'ok' */
    public static function state(): string
    {
        $job = self::job();

        return Rules::cronState($job, $job !== null ? Rules::lastSuccess(self::logEntries(), $job['id']) : null, time());
    }

    /** Läuft auf dem Server ein Cron, der die Cronjobs per Konsole anstößt? */
    public static function hasServerCron(): bool
    {
        return Rules::serverCronSeen(self::logEntries(), time());
    }

    /**
     * Einträge des Cronjob-Logs, neueste zuerst, höchstens so alt wie der Nachweis für den Server-Cron.
     *
     * @return iterable<array{time: int, id: string, success: bool, environment: string}>
     */
    public static function logEntries(): iterable
    {
        $path = rex_path::log('cronjob.log');
        // Ohne diese Abfrage legte rex_log_file die Datei an.
        if (!is_file($path)) {
            return;
        }
        $oldest = time() - Rules::SERVER_CRON_DAYS * 86400;
        foreach (rex_log_file::factory($path) as $entry) {
            $time = (int) $entry->getTimestamp();
            if ($time < $oldest) {
                return;
            }
            $data = $entry->getData();
            yield ['time' => $time, 'id' => $data[1] ?? '', 'success' => ($data[0] ?? '') === 'SUCCESS', 'environment' => $data[4] ?? ''];
        }
    }

    /** Befehl für den Cron des Servers. */
    public static function serverCommand(): string
    {
        // @: Mit open_basedir warnt is_file() bei Pfaden außerhalb.
        return 'php "' . Rules::stablePath(rex_path::backend('bin/console'), static fn (string $path): bool => @is_file($path)) . '" cronjob:run';
    }

    /**
     * Legt den nächtlichen Lauf an, wenn er fehlt und die Website über die Server-Adresse erreichbar ist.
     * Mit Server-Cron nur für ihn, sonst auch für das Backend.
     *
     * @return ?string null bei Erfolg, sonst der Grund als Text
     */
    public static function create(): ?string
    {
        $server = Checklist::probeServer();
        if ($server->state !== State::Ok) {
            return $server->text;
        }
        $environment = self::hasServerCron() ? '|script|' : '|backend|script|';

        // Sperre: Zwei gleichzeitige Anfragen dürfen nicht zwei Einträge anlegen.
        $lock = 'seo_audit_setup_' . substr(md5(rex::getServer() . rex::getTable('cronjob')), 0, 16);
        $db = rex_sql::factory();
        if ((int) ($db->getArray('SELECT GET_LOCK(?, 5) AS ok', [$lock])[0]['ok'] ?? 0) !== 1) {
            return rex_i18n::rawMsg('seo_audit_setup_failed');
        }
        try {
            if (self::job() !== null) {
                return null;
            }
            $sql = rex_sql::factory();
            $sql->setTable(rex::getTable('cronjob'));
            // Standardsprache aus der config.yml: Die Konsole setzt rex::getProperty('lang') immer auf Englisch.
            $lang = Value::string(rex_file::getConfig(rex_path::coreData('config.yml'))['lang'] ?? 'de_de');
            $sql->setValue('name', rex_i18n::rawMsgInLocale('seo_audit_cronjob_name', $lang));
            $sql->setValue('description', '');
            $sql->setValue('type', AuditCronjob::class);
            $sql->setValue('parameters', json_encode([rex_string::normalize(AuditCronjob::class) . '_max_seconds' => '300']));
            $sql->setValue('interval', self::INTERVAL);
            $sql->setValue('nexttime', null);
            $sql->setValue('environment', $environment);
            $sql->setValue('execution_moment', 0);
            $sql->setValue('execution_start', '0000-00-00 00:00:00');
            $sql->setValue('status', 1);
            $sql->addGlobalCreateFields();
            $sql->addGlobalUpdateFields();
            $sql->insert();
            rex_cronjob_manager_sql::factory()->setNextTime((int) $sql->getLastId(), self::INTERVAL);
        } finally {
            $db->getArray('SELECT RELEASE_LOCK(?) AS ok', [$lock]);
        }

        return null;
    }
}
