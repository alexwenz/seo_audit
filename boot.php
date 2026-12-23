<?php

/** @var rex_addon $this */

rex_perm::register('seo_audit[]', null, rex_perm::GENERAL);
rex_perm::register('seo_audit[keywords]', null, rex_perm::OPTIONS);

// Slice-Markierungen für den Prüfabruf. Der Artikel-Zwischenspeicher kann im Frontend wie im Backend
// (und auf der Konsole) entstehen, deshalb überall registrieren. Ausgegeben werden sie nur im Prüfabruf.
// EARLY: vor bloecks (ebenfalls EARLY, aber erst bei PACKAGES_INCLUDED registriert), damit der Inhalt
// noch mit dem unveränderten PHP-Code beginnt.
rex_extension::register('SLICE_SHOW', [\SeoAudit\Redaxo\SliceMarkers::class, 'onSliceShow'], rex_extension::EARLY);

// Speichern markiert Seiten nur zur Prüfung vor; geprüft wird im Hintergrund,
// nie im Speicher-Request. Fehler dürfen das Speichern nie stören.
if (rex::isBackend()) {
    $seoAuditEnqueue = static function (rex_extension_point $ep): void {
        try {
            $repo = new \SeoAudit\Redaxo\PageRepository();
            if ($ep instanceof rex_extension_point_art_content_updated) {
                $article = $ep->getArticle();
                $id = $article->getId();
                $clang = $article->getClangId();
            } else {
                $id = \SeoAudit\Core\Value::int($ep->getParam('id', 0));
                $clang = \SeoAudit\Core\Value::int($ep->getParam('clang', 0));
            }
            if ($id > 0 && $clang > 0) {
                $repo->enqueue(new \SeoAudit\Core\PageRef(\SeoAudit\Core\PageRef::TYPE_ARTICLE, $id, $clang, ''));
            }
        } catch (\Throwable $e) {
            rex_logger::logException($e);
        }
    };
    foreach (['ART_CONTENT_UPDATED', 'ART_UPDATED', 'ART_STATUS'] as $seoAuditEp) {
        rex_extension::register($seoAuditEp, $seoAuditEnqueue);
    }

    rex_extension::register('ART_DELETED', static function (rex_extension_point $ep): void {
        try {
            $id = \SeoAudit\Core\Value::int($ep->getParam('id', 0));
            if ($id > 0) {
                (new \SeoAudit\Redaxo\PageRepository())->deleteArticle($id);
            }
        } catch (\Throwable $e) {
            rex_logger::logException($e);
        }
    });

    // Kategorie löschen: ART_DELETED feuert nur für Artikel. ART_PRE_DELETED gilt für Artikel
    // und Kategorien (samt allem darunter), CLANG_DELETED für eine ganze Sprache.
    rex_extension::register('ART_PRE_DELETED', static function (rex_extension_point $ep): void {
        try {
            $id = \SeoAudit\Core\Value::int($ep->getParam('id', 0));
            if ($id > 0) {
                (new \SeoAudit\Redaxo\PageRepository())->deleteArticleTree($id);
            }
        } catch (\Throwable $e) {
            rex_logger::logException($e);
        }
    }, rex_extension::LATE);

    rex_extension::register('CLANG_DELETED', static function (rex_extension_point $ep): void {
        try {
            $id = \SeoAudit\Core\Value::int($ep->getParam('id', 0));
            if ($id > 0) {
                (new \SeoAudit\Redaxo\PageRepository())->deleteClang($id);
                (new \SeoAudit\Redaxo\KeywordRepository())->deleteClang($id);
            }
        } catch (\Throwable $e) {
            rex_logger::logException($e);
        }
    });

    // Datensatz-Seiten des url-Addons (nur mit url): Speichern merkt die Seiten des Datensatzes vor,
    // Löschen entfernt ihre Zeilen. Der Tabellenname kommt aus dem YForm-Tabellenobjekt (schlichter
    // Name wie bei Url\Profile). Die Adresse selbst liefert erst die url-Zeile bei der Prüfung; gibt es
    // sie dann nicht, entfernt die Prüfung die Zeile wieder.
    if (\SeoAudit\Redaxo\UrlPageSource::available()) {
        $seoAuditUrlTable = static function (rex_extension_point $ep): string {
            $table = $ep->getParam('table');

            return $table instanceof rex_yform_manager_table ? $table->getTableName() : (is_string($table) ? $table : '');
        };
        $seoAuditUrlSaved = static function (rex_extension_point $ep) use ($seoAuditUrlTable): void {
            try {
                $dataId = \SeoAudit\Core\Value::int($ep->getParam('data_id', 0));
                if ($dataId <= 0) {
                    return;
                }
                $repo = new \SeoAudit\Redaxo\PageRepository();
                foreach (\SeoAudit\Redaxo\UrlPageSource::profilesOfTable($seoAuditUrlTable($ep)) as $profile) {
                    $clangs = $profile['clang'] !== null ? [$profile['clang']] : rex_clang::getAllIds();
                    foreach ($clangs as $clang) {
                        $repo->enqueue(new \SeoAudit\Core\PageRef(\SeoAudit\Core\PageRef::TYPE_URL, $dataId, (int) $clang, '', $profile['id']));
                    }
                }
            } catch (\Throwable $e) {
                rex_logger::logException($e);
            }
        };
        rex_extension::register('YFORM_DATA_ADDED', $seoAuditUrlSaved, rex_extension::LATE);
        rex_extension::register('YFORM_DATA_UPDATED', $seoAuditUrlSaved, rex_extension::LATE);
        rex_extension::register('YFORM_DATA_DELETED', static function (rex_extension_point $ep) use ($seoAuditUrlTable): void {
            try {
                $dataId = \SeoAudit\Core\Value::int($ep->getParam('data_id', 0));
                if ($dataId > 0) {
                    (new \SeoAudit\Redaxo\PageRepository())->deleteUrlDataset($seoAuditUrlTable($ep), $dataId);
                }
            } catch (\Throwable $e) {
                rex_logger::logException($e);
            }
        });
    }

    rex_extension::register('MEDIA_UPDATED', static function (rex_extension_point $ep): void {
        try {
            $file = \SeoAudit\Core\Value::string($ep->getParam('filename', ''));
            if ('' !== $file) {
                (new \SeoAudit\Redaxo\PageRepository())->enqueueByMedia($file);
            }
        } catch (\Throwable $e) {
            rex_logger::logException($e);
        }
    });
}

// Panel „SEO-Prüfung“ in der Artikelbearbeitung.
if (rex::isBackend()) {
    rex_api_function::register('seo_audit_check', \SeoAudit\Redaxo\Api\CheckApi::class);
    rex_api_function::register('seo_audit_keyword', \SeoAudit\Redaxo\Api\KeywordApi::class);
    rex_api_function::register('seo_audit_batch', \SeoAudit\Redaxo\Api\BatchApi::class);
    rex_api_function::register('seo_audit_site', \SeoAudit\Redaxo\Api\SiteApi::class);
    rex_api_function::register('seo_audit_setup', \SeoAudit\Redaxo\Api\SetupApi::class);

    $seoAuditUser = rex::getUser();
    if ($seoAuditUser !== null && $seoAuditUser->hasPerm('seo_audit[]')) {
        rex_view::addCssFile($this->getAssetsUrl('seo_audit.css'));
        rex_view::addJsFile($this->getAssetsUrl('seo_audit.js'));
        // EARLY: Platzhalter, damit das Panel oben steht (unter den Metadaten, über URL und SEO-Daten).
        rex_extension::register('STRUCTURE_CONTENT_SIDEBAR', [\SeoAudit\Redaxo\Sidebar::class, 'placeholder'], rex_extension::EARLY);
        // LATE: Das SEO-Panel von yrewrite speichert beim Rendern seines Panels. Erst danach
        // stimmt der Vergleich des Stands, und das Panel erkennt die Änderung sofort.
        rex_extension::register('STRUCTURE_CONTENT_SIDEBAR', [\SeoAudit\Redaxo\Sidebar::class, 'render'], rex_extension::LATE);
        // Spalte „SEO“ in der Strukturverwaltung (abschaltbar in den Einstellungen).
        if (\SeoAudit\Redaxo\Settings::structureColumn()) {
            rex_extension::register('PAGE_STRUCTURE_HEADER', [\SeoAudit\Redaxo\StructureColumn::class, 'register']);
        }
    }

    // Eine Panel-Anfrage, die nicht in der Schnittstelle selbst beantwortet wurde
    // (ungültiges oder fehlendes CSRF-Token, keine Sitzung), bekommt 403 statt der Backend-Seite.
    rex_extension::register('OUTPUT_FILTER', static function (rex_extension_point $ep) {
        if (!in_array(rex_request('rex-api-call', 'string'), ['seo_audit_check', 'seo_audit_keyword', 'seo_audit_batch', 'seo_audit_site', 'seo_audit_setup'], true)) {
            return $ep->getSubject();
        }
        rex_response::setStatus(rex_response::HTTP_FORBIDDEN);
        rex_response::sendContentType('application/json');
        rex_response::sendCacheControl('private, no-store');

        return (string) json_encode(['error' => rex_i18n::rawMsg('seo_audit_api_csrf')]);
    }, rex_extension::LATE);
}

// Prüfabruf für eine andere yrewrite-Domain: deren Host setzen, bevor yrewrite die Domain wählt.
if (rex::isFrontend()) {
    try {
        \SeoAudit\Redaxo\AuditRequest::applyDomain();
    } catch (\Throwable $e) {
        rex_logger::logException($e);
    }
}

// Prüf-Requests überspringen ggf. ein Gate (z. B. DocCheck). Ihre Antwort darf
// deshalb in keinem Seiten-Cache oder Proxy landen und nicht indexiert werden.
if (rex::isFrontend()) {
    rex_extension::register('OUTPUT_FILTER', static function (rex_extension_point $ep) {
        try {
            if (\SeoAudit\Redaxo\AuditRequest::isAuditRequest()) {
                rex_response::sendCacheControl('private, no-store');
                rex_response::setHeader('X-Robots-Tag', 'noindex');
            }
        } catch (\Throwable $e) {
            rex_logger::logException($e);
        }
    }, rex_extension::LATE);
}

// Lesende Abrufe über das Addon „api“ (Token und Rechte verwaltet es selbst). Auch im Backend anmelden,
// sonst fehlen die Rechte in der Token-Verwaltung.
if (rex_addon::get('api')->isAvailable() && class_exists(\FriendsOfRedaxo\Api\RouteCollection::class) && class_exists(\FriendsOfRedaxo\Api\RoutePackage::class)) {
    \FriendsOfRedaxo\Api\RouteCollection::registerRoutePackage(new \SeoAudit\Redaxo\ApiRoutes());
}

// Cronjob-Typ „Alle Seiten prüfen“. Auf jedem Request registrieren (auch Konsole und Cronjob-Script),
// sonst instanziiert rex_cronjob::factory() den Typ nicht.
if (rex_addon::get('cronjob')->isAvailable()) {
    rex_cronjob_manager::registerType(\SeoAudit\Redaxo\AuditCronjob::class);
}
