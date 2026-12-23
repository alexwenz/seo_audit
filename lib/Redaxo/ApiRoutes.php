<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use FriendsOfRedaxo\Api\Auth\BearerAuth;
use FriendsOfRedaxo\Api\RouteCollection;
use FriendsOfRedaxo\Api\RoutePackage;
use rex;
use rex_addon;
use rex_category;
use rex_clang;
use rex_i18n;
use rex_logger;
use rex_path;
use rex_response;
use SeoAudit\Core\Finding;
use SeoAudit\Core\PageRef;
use SeoAudit\Core\Severity;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Route;
use Throwable;

/**
 * Lesende Abrufe für das Addon „api“: Stand der Website, Seiten und Befunde als JSON.
 *
 * Anmeldung per Bearer-Token; jede Route hat ihr eigenes Recht (Scope = Name der Route), weil die Befunde
 * Textauszüge und die Listen Seitennamen enthalten, auch von Offline-Seiten und aus geschützten Bereichen. Das Token gilt für die ganze
 * Website, Kategorie- und Sprachrechte einzelner Nutzer gibt es hier nicht. Nichts davon schreibt oder prüft.
 *
 * Nur laden, wenn das Addon „api“ verfügbar ist (boot.php).
 *
 * @phpstan-import-type Row from Overview
 */
final class ApiRoutes extends RoutePackage
{
    private const MAX_INT = 999999999;

    public function loadRoutes(): void
    {
        $clang = ['type' => 'string', 'required' => false, 'default' => '', 'description' => 'Sprache: ID oder Kürzel (z. B. 1 oder de); leer = alle Sprachen'];
        $type = ['type' => 'string', 'required' => false, 'default' => '', 'description' => 'article oder url (Seiten des url-Addons); leer = alle'];
        $red = ['type' => 'int', 'required' => false, 'default' => 0, 'description' => '1 = nur Seiten mit roter Ampel'];
        $online = ['type' => 'int', 'required' => false, 'default' => 0, 'description' => '1 = nur Online-Seiten'];
        $page = ['type' => 'int', 'required' => false, 'default' => 1, 'description' => 'Seite der Liste, ab 1'];

        self::route('seo_audit/status', 'status', 'SEO-Prüfung: Kurzstand der Website (nur Online-Seiten)', ['clang' => $clang]);
        self::route('seo_audit/pages', 'pages', 'SEO-Prüfung: alle Seiten mit Punktzahl und Ampeln, wie in der Übersicht. Nennt ohne online=1 auch Namen von Offline-Seiten', [
            'clang' => $clang,
            'category' => ['type' => 'int', 'required' => false, 'default' => 0, 'description' => 'Kategorie-ID, samt Unterkategorien; 0 = alle'],
            'type' => $type,
            'red' => $red,
            'online' => $online,
            'sort' => ['type' => 'string', 'required' => false, 'default' => 'page', 'description' => implode(', ', Overview::COLUMNS)],
            'dir' => ['type' => 'string', 'required' => false, 'default' => 'asc', 'description' => 'asc oder desc'],
            'page' => $page,
            'per_page' => ['type' => 'int', 'required' => false, 'default' => 100, 'description' => 'Einträge je Seite, höchstens 500'],
        ]);
        self::route('seo_audit/findings', 'findings', 'SEO-Prüfung: Befunde und Verbesserungsvorschläge je Seite. Enthält Textauszüge, auch von Offline-Seiten und aus geschützten Bereichen', [
            'clang' => $clang,
            'type' => $type,
            'id' => ['type' => 'int', 'required' => false, 'default' => 0, 'description' => 'nur diese Seite: Artikel-ID, mit type=url die ID des Datensatzes'],
            'profile' => ['type' => 'int', 'required' => false, 'default' => 0, 'description' => 'Profil des url-Addons, nur mit type=url'],
            'red' => $red,
            'online' => $online,
            'page' => $page,
            'per_page' => ['type' => 'int', 'required' => false, 'default' => 20, 'description' => 'Seiten je Abruf, höchstens 100'],
        ]);
    }

    /** @param array<string, array<string, mixed>> $query Beschreibung der Parameter für die OpenAPI-Ansicht */
    private static function route(string $name, string $method, string $description, array $query): void
    {
        RouteCollection::registerRoute(
            $name,
            new Route($name, ['_controller' => self::class . '::' . $method, 'query' => $query], [], [], '', [], ['GET']),
            $description,
            null,
            new BearerAuth(),
            ['seo_audit'],
        );
    }

    public static function status(): JsonResponse
    {
        return self::answer(static function (): array {
            $rows = self::rows(self::clang((new ApiParams($_GET))->string('clang')), online: true);
            $tally = new CategoryTally();
            $stale = 0;
            $last = '';
            foreach ($rows as $row) {
                $tally->add($row['state'], $row['lights']);
                $stale += in_array('stale', $row['status'], true) ? 1 : 0;
                $last = max($last, $row['checkedAt']);
            }
            $kpis = Kpis::compute($rows);
            $rated = array_filter($rows, static fn (array $row): bool => $row['current'] && $row['state'] === 'ok') !== [];

            return [
                'generated_at' => date('c'),
                'addon_version' => rex_addon::get('seo_audit')->getVersion(),
                'light' => $tally->color(),
                'score' => $kpis['avg'],
                'pages' => ['total' => $tally->total()] + $tally->counts() + ['stale' => $stale],
                // Ohne eine Seite mit aktueller Bewertung ist die Zahl unbekannt, nicht 0.
                'open_findings' => $rated ? $kpis['open'] : null,
                'possible_gain' => $kpis['gain'],
                'last_checked_at' => ApiOutput::time($last),
                'site' => self::site(),
            ];
        });
    }

    public static function pages(): JsonResponse
    {
        return self::answer(static function (): array {
            $params = new ApiParams($_GET);
            $query = [
                'clang' => $params->string('clang'),
                'category' => $params->int('category', 0, 0, self::MAX_INT),
                'type' => $params->enum('type', '', [PageRef::TYPE_ARTICLE, PageRef::TYPE_URL]),
                'red' => $params->bool('red'),
                'online' => $params->bool('online'),
                'sort' => $params->enum('sort', 'page', Overview::COLUMNS),
                'dir' => $params->enum('dir', 'asc', ['asc', 'desc']),
                'page' => $params->int('page', 1, 1, self::MAX_INT),
                'per_page' => $params->int('per_page', 100, 1, 500),
            ];
            if ($query['category'] > 0 && rex_category::get($query['category']) === null) {
                throw new ApiInputException('category does not exist');
            }
            $rows = self::rows(self::clang($query['clang']), $query['online'], $query['red'], $query['type'], $query['category'], $query['sort'], $query['dir']);

            return self::paged($rows, $query['page'], $query['per_page'], self::page(...));
        });
    }

    public static function findings(): JsonResponse
    {
        return self::answer(static function (): ?array {
            $params = new ApiParams($_GET);
            $query = [
                'clang' => $params->string('clang'),
                'type' => $params->enum('type', '', [PageRef::TYPE_ARTICLE, PageRef::TYPE_URL]),
                'id' => $params->int('id', 0, 0, self::MAX_INT),
                'profile' => $params->int('profile', 0, 0, self::MAX_INT),
                'red' => $params->bool('red'),
                'online' => $params->bool('online'),
                'page' => $params->int('page', 1, 1, self::MAX_INT),
                'per_page' => $params->int('per_page', 20, 1, 100),
            ];
            // Artikel und Datensätze können dieselbe ID haben: Ohne Angabe ist der Artikel gemeint.
            $type = $query['id'] > 0 && $query['type'] === '' ? PageRef::TYPE_ARTICLE : $query['type'];
            if ($query['profile'] > 0 && $type !== PageRef::TYPE_URL) {
                throw new ApiInputException('profile requires type=url');
            }
            $rows = self::rows(self::clang($query['clang']), $query['online'], $query['red'], $type, id: $query['id'], profile: $query['profile']);
            // Mit Filter heißt leer nur „passt nicht“: Dann kommt eine leere Liste.
            if ($query['id'] > 0 && $rows === [] && !$query['red'] && !$query['online']) {
                return null;
            }

            return self::paged($rows, $query['page'], $query['per_page'], self::pageWithFindings(...));
        });
    }

    /**
     * @param Row $row
     * @return array<string, mixed>
     */
    private static function page(array $row): array
    {
        $title = null;
        if ($row['top'] !== null) {
            $key = $row['top']['messageKey'];
            $title = Titles::entry($key, $row['top']['count'], $key !== '' && rex_i18n::hasMsg($key) ? rex_i18n::rawMsg($key) : $row['top']['checkId']);
        }

        return ApiOutput::page($row, self::backendUrl($row), $title);
    }

    /**
     * @param Row $row
     * @return array<string, mixed>
     */
    private static function pageWithFindings(array $row): array
    {
        $ref = new PageRef($row['type'], $row['id'], $row['clang'], $row['path'], $row['profile']);
        $stored = $row['state'] === 'ok' ? (new PageRepository())->find($ref) : null;
        $findings = [];
        $passed = $stored !== null ? 0 : null;
        foreach ($stored !== null ? PanelEntries::forRow($ref, $stored, true)['groups'] : [] as $group) {
            foreach ($group['entries'] ?? [] as $entry) {
                $findings[] = ApiOutput::finding($entry, $row['current']);
            }
            if ($group['key'] === 'green') {
                $passed = count($group['items'] ?? []);
            }
        }

        return self::page($row) + ['findings' => $findings, 'passed_checks' => $passed];
    }

    /** @return list<Row> */
    private static function rows(int $clang, bool $online = false, bool $red = false, string $type = '', int $category = 0, string $sort = 'page', string $dir = 'asc', int $id = 0, int $profile = 0): array
    {
        return Overview::allRows(['category' => $category, 'clang' => $clang, 'red' => $red, 'hideOffline' => $online, 'sort' => $sort, 'dir' => $dir, 'type' => $type, 'id' => $id, 'profile' => $profile]);
    }

    /**
     * @param list<Row> $rows
     * @param callable(Row): array<string, mixed> $format
     * @return array{data: list<array<string, mixed>>, meta: array{page: int, per_page: int, total: int}}
     */
    private static function paged(array $rows, int $page, int $perPage, callable $format): array
    {
        return [
            'data' => array_map($format, array_slice($rows, ($page - 1) * $perPage, $perPage)),
            'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => count($rows)],
        ];
    }

    /** ID oder Kürzel; 0 = alle Sprachen. */
    private static function clang(string $value): int
    {
        if ($value === '') {
            return 0;
        }
        foreach (rex_clang::getAll() as $clang) {
            if ($value === (string) $clang->getId() || strcasecmp($value, $clang->getCode()) === 0) {
                return $clang->getId();
            }
        }
        throw new ApiInputException('clang must be the id or code of an existing language');
    }

    /** @return ?array{checked_at: ?string, warnings: int} Prüfung von robots.txt und llms.txt */
    private static function site(): ?array
    {
        $stored = SiteChecks::stored();
        if ($stored === null) {
            return null;
        }
        $warnings = 0;
        foreach (array_merge(...array_column($stored['sites'], 'findings')) as $data) {
            $warnings += in_array(Finding::fromArray($data)->severity, [Severity::Warning, Severity::Error, Severity::Blocker], true) ? 1 : 0;
        }

        return ['checked_at' => ApiOutput::time((string) $stored['checked_at']), 'warnings' => $warnings];
    }

    /** @param Row $row */
    private static function backendUrl(array $row): string
    {
        $query = http_build_query(['page' => 'seo_audit/page', 'type' => $row['type'], 'id' => $row['id'], 'profile' => $row['profile'], 'clang' => $row['clang']], '', '&');

        return rtrim((string) rex::getServer(), '/') . '/' . basename(rex_path::backend()) . '/index.php?' . $query;
    }

    /** @param callable(): ?array<string, mixed> $load null: nicht gefunden */
    private static function answer(callable $load): JsonResponse
    {
        $status = 200;
        try {
            $data = $load();
            if ($data === null) {
                $status = 404;
                $data = ['error' => 'Page not found'];
            }
        } catch (ApiInputException $e) {
            $status = 400;
            $data = ['error' => $e->getMessage()];
        } catch (Throwable $e) {
            // Das Addon „api“ gäbe den Text der Ausnahme aus; der gehört nur ins Log.
            rex_logger::logException($e);
            $status = 500;
            $data = ['error' => 'Internal server error'];
        }
        // Kopfzeilen der Response übernimmt das Addon „api“ nicht.
        rex_response::setHeader('Cache-Control', 'private, no-store');

        $response = new JsonResponse(null, $status);
        $response->setEncodingOptions(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $response->setData($data);

        return $response;
    }
}
