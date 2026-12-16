<?php

rex_sql_table::get(rex::getTable('seo_audit_page'))
    ->ensurePrimaryIdColumn()
    ->ensureColumn(new rex_sql_column('type', 'varchar(10)'))
    ->ensureColumn(new rex_sql_column('profile_id', 'int(10) unsigned', false, '0'))
    ->ensureColumn(new rex_sql_column('ref_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('clang_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('focus_keyword', 'varchar(191)', false, ''))
    ->ensureColumn(new rex_sql_column('synonyms', 'text', true))
    ->ensureColumn(new rex_sql_column('checked_at', 'datetime', true))
    ->ensureColumn(new rex_sql_column('fingerprint', 'char(40)', false, ''))
    ->ensureColumn(new rex_sql_column('html_hash', 'char(40)', false, ''))
    ->ensureColumn(new rex_sql_column('score', 'tinyint(3) unsigned', true))
    ->ensureColumn(new rex_sql_column('light_seo', 'varchar(8)', false, ''))
    ->ensureColumn(new rex_sql_column('light_readability', 'varchar(8)', false, ''))
    ->ensureColumn(new rex_sql_column('light_geo', 'varchar(8)', false, ''))
    ->ensureColumn(new rex_sql_column('title', 'text', true))
    ->ensureColumn(new rex_sql_column('description', 'text', true))
    ->ensureColumn(new rex_sql_column('findings', 'longtext', true))
    ->ensureColumn(new rex_sql_column('media', 'longtext', true))
    ->ensureColumn(new rex_sql_column('mentions', 'longtext', true))
    ->ensureColumn(new rex_sql_column('linked_articles', 'longtext', true))
    ->ensureColumn(new rex_sql_column('keywords_version', 'char(40)', false, ''))
    ->ensureColumn(new rex_sql_column('queued', 'tinyint(1)', false, '0'))
    ->ensureColumn(new rex_sql_column('state', 'varchar(16)', false, 'ok'))
    ->ensureColumn(new rex_sql_column('state_reason', 'varchar(255)', false, ''))
    ->ensureColumn(new rex_sql_column('score_seo', 'tinyint(3) unsigned', true))
    ->ensureColumn(new rex_sql_column('score_readability', 'tinyint(3) unsigned', true))
    ->ensureColumn(new rex_sql_column('score_geo', 'tinyint(3) unsigned', true))
    ->ensureColumn(new rex_sql_column('gain', 'tinyint(3) unsigned', true))
    ->ensureColumn(new rex_sql_column('top_check', 'varchar(64)', false, ''))
    ->ensureColumn(new rex_sql_column('top_message_key', 'varchar(191)', false, ''))
    ->ensureColumn(new rex_sql_column('top_count', 'smallint(5) unsigned', false, '0'))
    ->ensureColumn(new rex_sql_column('top_impact', 'tinyint(3) unsigned', true))
    ->ensureColumn(new rex_sql_column('open_count', 'smallint(5) unsigned', false, '0'))
    ->ensureColumn(new rex_sql_column('outcomes', 'longtext', true))
    ->ensureColumn(new rex_sql_column('score_version', 'smallint(5) unsigned', false, '0'))
    ->ensureIndex(new rex_sql_index('uniq_page', ['type', 'profile_id', 'ref_id', 'clang_id'], rex_sql_index::UNIQUE))
    ->ensure();

rex_sql_table::get(rex::getTable('seo_audit_keyword'))
    ->ensurePrimaryIdColumn()
    ->ensureColumn(new rex_sql_column('clang_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('keyword', 'varchar(191)'))
    ->ensureColumn(new rex_sql_column('synonyms', 'text', true))
    ->ensureColumn(new rex_sql_column('note', 'text', true))
    ->ensureColumn(new rex_sql_column('createdate', 'datetime', true))
    ->ensureIndex(new rex_sql_index('uniq_keyword', ['clang_id', 'keyword'], rex_sql_index::UNIQUE))
    ->ensure();

if (!rex_config::has('seo_audit', 'token_secret')) {
    rex_config::set('seo_audit', 'token_secret', bin2hex(random_bytes(32)));
    // Server-Adresse dazu merken; gehört der Schlüssel später zu einer anderen (Dump), erneuert ihn AuditRequest::secret().
    rex_config::set('seo_audit', 'token_secret_server', (string) rex::getServer());
}

// Einrichtung: Wer schon geprüft hat, braucht sie nicht mehr. Klassenlos wie der Rest dieser Datei.
if (!rex_config::has('seo_audit', 'setup_done')) {
    $seoAuditChecked = rex_sql::factory()->getArray('SELECT 1 FROM ' . rex::getTable('seo_audit_page') . ' WHERE checked_at IS NOT NULL LIMIT 1') !== [];
    rex_config::set('seo_audit', 'setup_done', $seoAuditChecked ? 1 : 0);
}

// Artikel-Zwischenspeicher leeren, damit alle Artikel die Slice-Markierungen für den Prüfabruf bekommen
// (läuft über update.php auch beim Update). Klassenlos: Beim Installer-Update gilt noch der alte Autoloader.
include __DIR__ . '/install/clear_article_cache.php';
