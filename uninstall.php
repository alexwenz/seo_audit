<?php

rex_sql_table::get(rex::getTable('seo_audit_page'))->drop();
rex_sql_table::get(rex::getTable('seo_audit_keyword'))->drop();
rex_config::removeNamespace('seo_audit');

// Der Cronjob-Eintrag gehört dem Addon: ohne ihn meldet der Cronjob jede Nacht „Class … not found“.
// Das Cronjob-Addon kann schon fehlen (Tabelle weg) oder deaktiviert sein (Tabelle da); beides ist in Ordnung.
$cronjobTable = rex_sql_table::get(rex::getTable('cronjob'));
if ($cronjobTable->exists()) {
    rex_sql::factory()->setQuery(
        'DELETE FROM ' . rex::getTable('cronjob') . ' WHERE type = ?',
        ['SeoAudit\Redaxo\AuditCronjob'],
    );
}

// Artikel-Zwischenspeicher leeren: Er enthält den Code der Slice-Markierungen, der ohne das Addon
// nichts mehr ausgibt, aber erst mit dem Leeren verschwindet. Klassenlos, siehe die eingebundene Datei.
include __DIR__ . '/install/clear_article_cache.php';
