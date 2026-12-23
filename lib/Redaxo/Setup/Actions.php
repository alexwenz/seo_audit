<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\Setup;

use rex_category;
use rex_config;
use rex_i18n;
use rex_logger;
use SeoAudit\Redaxo\Renderer;
use SeoAudit\Redaxo\SeocheckupImport;
use Throwable;

/** Führt aus, was in der Checkliste gewählt wurde. Wiederholbar, legt nichts doppelt an. */
final class Actions
{
    private const CRON_KEYS = ['cron_missing', 'cron_inactive', 'cron_failed', 'cron_overdue'];

    /**
     * Speichert Zugangsdaten, prüft, ob eine Domain erreichbar ist, und führt dann die Aktionen aus. Eine
     * gescheiterte Aktion hält die anderen nicht auf. Ob die Einrichtung damit erledigt ist, entscheidet der Aufrufer.
     *
     * @return array{reachable: bool, errors: array<string, string>} errors: Zeilenschlüssel => Text
     */
    public static function apply(ApplyInput $input): array
    {
        if ($input->authUser !== null) {
            rex_config::set('seo_audit', 'basic_auth_user', trim($input->authUser));
        }
        if ($input->authPassword !== null && $input->authPassword !== '') {
            rex_config::set('seo_audit', 'basic_auth_password', $input->authPassword);
        }
        if ($input->sslSkip !== null) {
            rex_config::set('seo_audit', 'ssl_verify', $input->sslSkip ? 0 : 1);
        }

        if (!self::reachable()) {
            return ['reachable' => false, 'errors' => []];
        }

        $errors = [];
        if ($input->protected !== null) {
            self::attempt($errors, 'protected', static function () use ($input): ?string {
                $ids = array_values(array_filter($input->protected ?? [], static fn (int $id): bool => rex_category::get($id) !== null));
                rex_config::set('seo_audit', 'restricted_categories', $ids);
                Answers::markAnswered('protected');
                // Wer Kategorien einträgt, will wissen, wenn später eine fehlt.
                if ($ids !== []) {
                    Answers::unignore('protected');
                }

                return null;
            });
        }
        self::attempt($errors, 'cron', static function () use ($input): ?string {
            if (!CronSetup::available() || CronSetup::job() !== null) {
                return null;
            }
            if (!$input->cron) {
                if ($input->remember) {
                    Answers::ignore('cron_missing');
                }

                return null;
            }
            $problem = CronSetup::create();
            if ($problem === null) {
                foreach (self::CRON_KEYS as $key) {
                    Answers::unignore($key);
                }
            }

            return $problem;
        });
        self::attempt($errors, 'import', static function () use ($input): ?string {
            if (!SeocheckupImport::available() || SeocheckupImport::pending()['count'] === 0) {
                return null;
            }
            if ($input->import) {
                SeocheckupImport::run();
            }
            if ($input->import || $input->remember) {
                // Nach der Übernahme ebenso: Ein Keyword, das die Redaktion leert, darf nicht zurückkommen.
                Answers::ignore('import');
            }

            return null;
        });
        foreach ($input->roles as $role) {
            self::attempt($errors, 'role', static function () use ($role): ?string {
                RoleSetup::grant($role);

                return null;
            });
        }

        return ['reachable' => true, 'errors' => $errors];
    }

    /** Einrichtung ohne Änderungen beenden. Was angeboten war, gilt als abgelehnt. */
    public static function skip(): void
    {
        if (CronSetup::available() && CronSetup::job() === null) {
            Answers::ignore('cron_missing');
        }
        if (SeocheckupImport::available() && SeocheckupImport::pending()['count'] > 0) {
            Answers::ignore('import');
        }
        Answers::finish();
    }

    private static function reachable(): bool
    {
        $renderer = new Renderer();
        foreach (Checklist::sites() as $site) {
            $domain = Checklist::domain($site);
            if (Renderer::reachable($renderer->probe($domain), $domain)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, string> $errors
     * @param callable(): ?string   $action null bei Erfolg, sonst der Grund
     */
    private static function attempt(array &$errors, string $key, callable $action): void
    {
        try {
            $problem = $action();
        } catch (Throwable $e) {
            rex_logger::logException($e);
            $problem = rex_i18n::rawMsg('seo_audit_setup_failed');
        }
        if ($problem !== null) {
            $errors[$key] = $problem;
        }
    }
}
