<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_cronjob;
use rex_i18n;
use rex_logger;
use Throwable;

/** Cronjob-Typ: neue und geänderte oder alle Seiten prüfen (siehe Run::all). */
final class AuditCronjob extends rex_cronjob
{
    public function execute(): bool
    {
        $problem = Run::originProblem();
        if ($problem !== null) {
            $this->setMessage(rex_i18n::msg($problem));

            return false;
        }

        try {
            $result = Run::all(Run::cronBudget($this->getParam('max_seconds', 300), (int) ini_get('max_execution_time')), changedOnly: $this->getParam('scope', 'changed') !== 'all');
        } catch (Throwable $e) {
            rex_logger::logException($e);
            $this->setMessage(rex_i18n::msg('seo_audit_run_failed'));

            return false;
        }

        $message = rex_i18n::msg('seo_audit_run_summary', (string) $result['processed'], (string) $result['remaining'], (string) $result['pruned']);
        if ($result['siteSkipped']) {
            $message .= ' ' . rex_i18n::msg('seo_audit_run_site_skipped');
        } elseif (!$result['site']) {
            $message .= ' ' . rex_i18n::msg('seo_audit_command_site_failed');
        }
        $this->setMessage($message);

        return true;
    }

    public function getTypeName(): string
    {
        return rex_i18n::msg('seo_audit_cronjob_name');
    }

    public function getEnvironments(): array
    {
        return ['backend', 'script'];
    }

    public function getParamFields(): array
    {
        return [
            [
                'label' => rex_i18n::msg('seo_audit_cronjob_scope'),
                'name' => 'scope',
                'type' => 'select',
                'options' => [
                    'changed' => rex_i18n::msg('seo_audit_cronjob_scope_changed'),
                    'all' => rex_i18n::msg('seo_audit_cronjob_scope_all'),
                ],
                'default' => 'changed',
                'notice' => rex_i18n::msg('seo_audit_cronjob_scope_notice', (string) Run::ROUNDS),
            ],
            [
                'label' => rex_i18n::msg('seo_audit_cronjob_max_seconds'),
                'name' => 'max_seconds',
                'type' => 'text',
                'default' => '300',
                'notice' => rex_i18n::msg('seo_audit_cronjob_max_seconds_notice'),
            ],
        ];
    }
}
