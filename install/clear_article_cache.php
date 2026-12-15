<?php

// Löscht den Inhalts-Zwischenspeicher aller Artikel und Sprachen (`<id>.<clang>.content`,
// siehe rex_article_cache::deleteContent()). Meta-Daten und Listen bleiben.
//
// Bewusst ohne Klasse und nur mit Core-APIs: Beim Update über den Installer läuft install.php aus dem
// neuen Paket, solange noch die alten Dateien und deren Autoloader gelten; bei der Deinstallation eines
// deaktivierten Addons gibt es gar kein lib/-Autoloading. Eine Addon-Klasse wäre dann nicht ladbar.
// Eingebunden von install.php (Installation und Update) und uninstall.php.

$seoAuditArticleCacheDir = rex_path::addonCache('structure');
if (is_dir($seoAuditArticleCacheDir)) {
    foreach (rex_finder::factory($seoAuditArticleCacheDir)->filesOnly() as $seoAuditArticleCacheFile) {
        if (str_ends_with($seoAuditArticleCacheFile->getFilename(), '.content')) {
            rex_file::delete($seoAuditArticleCacheFile->getPathname());
        }
    }
}
unset($seoAuditArticleCacheDir, $seoAuditArticleCacheFile);
