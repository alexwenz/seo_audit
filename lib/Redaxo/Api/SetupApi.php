<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\Api;

use rex;
use rex_api_function;
use rex_i18n;
use rex_logger;
use rex_request;
use rex_response;
use SeoAudit\Core\Value;
use SeoAudit\Redaxo\Setup\Actions;
use SeoAudit\Redaxo\Setup\Answers;
use SeoAudit\Redaxo\Setup\ApplyInput;
use SeoAudit\Redaxo\Setup\Checklist;
use SeoAudit\Redaxo\Setup\Row;
use SeoAudit\Redaxo\Setup\View;

/**
 * seo_audit_setup: Einrichtungs-Checkliste.
 *
 * POST, CSRF-Token (vom Core geprüft), nur Admins. Aktionen: probe (Testabruf einer Domain oder der
 * Server-Adresse: {state, html}), apply (Auswahl ausführen: {reachable, partly, rows}), skip ({ok}),
 * ignore und unignore (Meldung ab- und anschalten: {html}).
 */
final class SetupApi extends rex_api_function
{
    protected function requiresCsrfProtection(): bool
    {
        return true;
    }

    public function execute()
    {
        $user = rex::getUser();
        if (!rex::isBackend() || $user === null || !$user->isAdmin()) {
            self::fail(rex_response::HTTP_FORBIDDEN, 'seo_audit_api_forbidden');
        }
        if (rex_request::requestMethod() !== 'post') {
            self::fail('405 Method Not Allowed', 'seo_audit_api_post_only');
        }

        // Testabrufe dauern je Domain bis zu 15 Sekunden: andere Backend-Tabs nicht so lange blockieren.
        session_write_close();
        @set_time_limit(0);

        try {
            $data = match (rex_post('action', 'string', '')) {
                'probe' => self::probe(),
                'apply' => self::apply(),
                'skip' => self::skip(),
                'ignore' => self::ignore(true),
                'unignore' => self::ignore(false),
                default => null,
            };
        } catch (\Throwable $e) {
            rex_logger::logException($e);
            self::fail(rex_response::HTTP_INTERNAL_ERROR, 'seo_audit_api_failed');
        }
        if ($data === null) {
            self::fail(rex_response::HTTP_BAD_REQUEST, 'seo_audit_api_invalid_action');
        }

        rex_response::cleanOutputBuffers();
        rex_response::sendCacheControl('private, no-store');
        rex_response::sendJson($data);
        exit;
    }

    /** @return array{state: string, html: string}|null */
    private static function probe(): ?array
    {
        if (rex_post('server', 'bool', false)) {
            $row = Checklist::probeServer();
        } else {
            $site = rex_post('site', 'string', '');
            // Nur Namen eigener Domains, nie eine Adresse aus der Anfrage.
            if (!in_array($site, Checklist::sites(), true)) {
                return null;
            }
            $row = Checklist::probeSite($site);
        }

        return ['state' => $row->state->value, 'html' => View::row($row)];
    }

    /** @return array{reachable: bool, partly: bool, rows: ?string} rows ist null, wenn nichts erreichbar war */
    private static function apply(): array
    {
        $ids = static fn (string $name): array => array_values(array_filter(array_map(Value::int(...), rex_post($name, 'array', [])), static fn (int $id): bool => $id > 0));
        $categories = $ids('categories');
        $protected = match (rex_post('protected', 'string', '')) {
            'no' => [],
            'yes' => $categories !== [] ? $categories : null,
            default => null,
        };
        if (Answers::answered('protected')) {
            // Formular aus einem alten Tab: Die Antwort steht schon fest und ändert sich nur in den Einstellungen.
            $protected = null;
        }
        $result = Actions::apply(new ApplyInput(
            cron: rex_post('cron', 'bool', false),
            import: rex_post('import', 'bool', false),
            protected: $protected,
            roles: $ids('roles'),
            authUser: rex_post('basic_auth_user', 'string', null),
            authPassword: rex_post('basic_auth_password', 'string', null),
            sslSkip: rex_post('ssl_offered', 'bool', false) ? rex_post('ssl_skip', 'bool', false) : null,
        ));
        if (!$result['reachable']) {
            return ['reachable' => false, 'partly' => false, 'rows' => null];
        }
        if (rex_post('run', 'bool', false)) {
            Answers::finish();
        }

        return ['reachable' => true, 'partly' => $result['errors'] !== [], 'rows' => View::rows(Checklist::rows(), $result['errors'])];
    }

    /** @return array{ok: bool} */
    private static function skip(): array
    {
        Actions::skip();

        return ['ok' => true];
    }

    /** @return array{html: string}|null */
    private static function ignore(bool $ignore): ?array
    {
        $key = rex_post('key', 'string', '');
        if (!in_array($key, Answers::IGNORABLE, true)) {
            return null;
        }
        $ignore ? Answers::ignore($key) : Answers::unignore($key);
        $rowKey = str_starts_with($key, 'cron_') ? 'cron' : $key;
        $rows = array_filter(Checklist::rows(), static fn (Row $row): bool => $row->key === $rowKey);

        return ['html' => View::rows(array_values($rows))];
    }

    private static function fail(string $status, string $messageKey): never
    {
        rex_response::cleanOutputBuffers();
        rex_response::setStatus($status);
        rex_response::sendCacheControl('private, no-store');
        rex_response::sendJson(['error' => rex_i18n::rawMsg($messageKey)]);
        exit;
    }
}
