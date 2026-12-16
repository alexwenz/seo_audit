<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\Setup;

use rex;
use rex_category;
use rex_i18n;
use rex_path;
use rex_yrewrite_domain;
use SeoAudit\Redaxo\Display;
use SeoAudit\Redaxo\Messages;
use SeoAudit\Redaxo\PageDomain;
use SeoAudit\Redaxo\RedirectReason;
use SeoAudit\Redaxo\Renderer;
use SeoAudit\Redaxo\RenderResult;
use SeoAudit\Redaxo\SeocheckupImport;
use SeoAudit\Redaxo\Settings;

/** Stellt fest, was eingerichtet ist und was fehlt. Ändert nichts. */
final class Checklist
{
    /**
     * Alle Zeilen ohne HTTP-Abruf. Zeilen mit data['probe'] = true warten auf probeSite() bzw. probeServer().
     *
     * @return list<Row>
     */
    public static function rows(): array
    {
        $rows = [];
        foreach (self::sites() as $site) {
            $rows[] = new Row('site', State::Hint, self::t('seo_audit_setup_site_wait', self::siteLabel($site)), data: ['probe' => true, 'site' => $site]);
        }
        $rows[] = self::server();
        if (CronSetup::available()) {
            $rows[] = CronSetup::hasServerCron()
                ? new Row('server_cron', State::Ok, self::t('seo_audit_setup_server_cron_ok'))
                : new Row('server_cron', State::Hint, self::t('seo_audit_setup_server_cron_none'), data: ['command' => CronSetup::serverCommand()]);
        }
        $rows[] = self::cron();
        $import = self::import();
        if ($import !== null) {
            $rows[] = $import;
        }
        foreach (RoleSetup::missing() as $role) {
            $rows[] = new Row('role', State::Hint, self::t('seo_audit_setup_role', $role['name']), data: ['id' => $role['id']]);
        }
        $rows[] = self::protected();

        return $rows;
    }

    /** @return list<string> Namen der yrewrite-Domains; [''] ohne Domain */
    public static function sites(): array
    {
        $names = array_map(static fn (rex_yrewrite_domain $d): string => $d->getName(), PageDomain::all());

        return $names !== [] ? $names : [''];
    }

    /** yrewrite-Domain zu einem Namen aus sites(); null für ''. */
    public static function domain(string $site): ?rex_yrewrite_domain
    {
        return $site === '' ? null : PageDomain::byAuthority($site);
    }

    public static function probeSite(string $site): Row
    {
        $domain = self::domain($site);
        $renderer = new Renderer();
        $result = $renderer->probe($domain);
        $label = self::siteLabel($site);
        if (Renderer::reachable($result, $domain)) {
            return new Row('site', State::Ok, self::t('seo_audit_setup_site_ok', $label), data: ['site' => $site]);
        }

        $data = ['site' => $site, 'credentials' => false, 'ssl' => false, 'backend' => null];
        $locked = $result->reason === 'seo_audit_unreachable_http 401';
        if ($locked || $result->reason === 'seo_audit_unreachable_connect') {
            $works = $renderer->access($domain)[$locked ? 'credentials' : 'ssl'];
            $data[$locked ? 'credentials' : 'ssl'] = $works;
            if (!$works && Renderer::serverOrigin() !== null && Renderer::serverOrigin() !== Renderer::currentOrigin()) {
                // Zugangsdaten und SSL-Schalter wirken nur für die Server-Adresse: dort weitermachen.
                $data['backend'] = rtrim((string) rex::getServer(), '/') . '/' . basename(rex_path::backend()) . '/index.php?page=seo_audit/overview';
            }
        }

        return new Row('site', State::Problem, self::t('seo_audit_setup_site_problem', $label, self::reason($result)), data: $data);
    }

    /** Erreicht der nächtliche Lauf die Website? Ruft ab wie er, bis zur ersten erreichbaren Domain. */
    public static function probeServer(): Row
    {
        $server = (string) rex::getServer();
        if (!self::serverUsable()) {
            return new Row('server', State::Problem, self::t('seo_audit_setup_server_https', $server), data: ['system' => true]);
        }
        $renderer = Renderer::nightly();
        $first = null;
        foreach (self::sites() as $site) {
            $domain = self::domain($site);
            $result = $renderer->probe($domain);
            if (Renderer::reachable($result, $domain)) {
                return new Row('server', State::Ok, self::t('seo_audit_setup_server_ok', $server));
            }
            $first ??= $result;
        }

        return new Row('server', State::Problem, self::t('seo_audit_setup_server_unreachable', $server, $first !== null ? self::reason($first) : ''), data: ['system' => true]);
    }

    /**
     * Was nach der Einrichtung noch zu melden ist, ohne HTTP-Abruf.
     *
     * @return list<Row>
     */
    public static function warnings(): array
    {
        return array_values(array_filter(
            [self::server(), self::cron()],
            static fn (Row $row): bool => in_array($row->state, [State::Problem, State::Open], true),
        ));
    }

    private static function server(): Row
    {
        $server = (string) rex::getServer();
        if (self::serverUsable()) {
            $probe = Renderer::serverOrigin() !== Renderer::currentOrigin();

            return new Row('server', $probe ? State::Hint : State::Ok, self::t($probe ? 'seo_audit_setup_server_wait' : 'seo_audit_setup_server_ok', $server), data: ['probe' => $probe]);
        }
        $declined = Answers::ignored('server');

        return new Row('server', $declined ? State::Hint : State::Problem, self::t('seo_audit_setup_server_https', $server), $declined, ['ignore' => 'server', 'system' => true]);
    }

    /** Wie Run::originProblem(), aber immer mit der Server-Adresse: Im Backend zählt dort die Adresse der Anfrage. */
    private static function serverUsable(): bool
    {
        return str_starts_with((string) Renderer::serverOrigin(), 'https://') || Settings::baseUrls() !== [];
    }

    private static function cron(): Row
    {
        if (!CronSetup::available()) {
            return new Row('cron', State::Hint, self::t('seo_audit_setup_cron_unavailable'));
        }
        $state = CronSetup::state();
        if ($state === 'ok') {
            return new Row('cron', State::Ok, self::t('seo_audit_setup_cron_ok'), data: ['state' => $state, 'list' => true]);
        }
        $declined = Answers::ignored('cron_' . $state);
        $rowState = $declined ? State::Hint : ($state === 'missing' ? State::Open : State::Problem);

        return new Row('cron', $rowState, self::t('seo_audit_setup_cron_' . $state), $declined, ['state' => $state, 'ignore' => 'cron_' . $state, 'list' => $state !== 'missing']);
    }

    private static function import(): ?Row
    {
        if (!SeocheckupImport::available()) {
            return null;
        }
        ['count' => $count, 'dropped' => $dropped] = SeocheckupImport::pending();
        if ($count === 0) {
            // Alles übernommen: SEO-CheckUp wird nicht mehr gebraucht, außer es hält noch Keywords unbekannter Seiten.
            return $dropped === 0
                ? new Row('import', State::Ok, self::t('seo_audit_settings_import_uninstall'))
                : new Row('import', State::Hint, self::t(Display::plural($dropped, 'seo_audit_setup_import_dropped'), (string) $dropped));
        }
        $declined = Answers::ignored('import');

        return new Row('import', $declined ? State::Hint : State::Open, self::t(Display::plural($count, 'seo_audit_setup_import'), (string) $count), $declined, ['count' => $count]);
    }

    private static function protected(): Row
    {
        $found = YcomAreas::find();
        if (!Answers::answered('protected')) {
            return new Row('protected', State::Question, self::t('seo_audit_setup_protected_question'), data: ['suggested' => $found['categories'], 'singles' => $found['singles']]);
        }
        $ids = Settings::idList('restricted_categories');
        $text = $ids === [] ? self::t('seo_audit_setup_protected_none') : self::t('seo_audit_setup_protected_ok', self::names($ids));

        // Von YCom geschützt, aber weder eingetragen noch unter einer eingetragenen Kategorie.
        $new = array_values(array_filter($found['categories'], static function (int $id) use ($ids): bool {
            $path = array_map('intval', rex_category::get($id)?->getPathAsArray() ?? []);

            return array_intersect([$id, ...$path], $ids) === [];
        }));
        if ($new === []) {
            return new Row('protected', State::Ok, $text);
        }

        return new Row('protected', State::Hint, $text . ' ' . self::t('seo_audit_setup_protected_new', self::names($new)), data: ['settings' => true]);
    }

    /** @param list<int> $ids */
    private static function names(array $ids): string
    {
        return implode(', ', array_map(static fn (int $id): string => rex_category::get($id)?->getName() ?? '#' . $id, $ids));
    }

    private static function siteLabel(string $site): string
    {
        return $site !== '' ? $site : (string) rex::getServer();
    }

    /** Grund eines gescheiterten Testabrufs als Klartext für Admins. */
    private static function reason(RenderResult $result): string
    {
        $target = RedirectReason::target($result->reason);
        if ($target !== null) {
            return self::t('seo_audit_setup_reason_redirect', $target);
        }
        [$key, $detail] = explode(' ', (string) $result->reason, 2) + [1 => ''];

        return match (true) {
            $key === 'seo_audit_unreachable_http' && $detail === '401' => self::t('seo_audit_setup_reason_locked'),
            $key === 'seo_audit_unreachable_http' => self::t('seo_audit_setup_reason_http', $detail),
            $key === 'seo_audit_unreachable_connect' => self::t('seo_audit_setup_reason_connect'),
            default => html_entity_decode(strip_tags(Messages::reason($result->reason)), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        };
    }

    private static function t(string $key, string ...$params): string
    {
        return rex_i18n::rawMsg($key, ...$params);
    }
}
