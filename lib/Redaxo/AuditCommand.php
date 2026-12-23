<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_article;
use rex_clang;
use rex_console_command;
use rex_i18n;
use rex_logger;
use SeoAudit\Core\PageRef;
use SeoAudit\Core\Value;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

/** seo_audit:check: alle Seiten oder einzelne Artikel prüfen. */
final class AuditCommand extends rex_console_command
{
    protected function configure(): void
    {
        $this
            ->setName('seo_audit:check')
            ->setDescription('Checks all pages (or single articles with --article) and stores the results.')
            ->addOption('article', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Check only this article ID (can be repeated)')
            ->addOption('clang', null, InputOption::VALUE_REQUIRED, 'With --article: only this language ID (default: all languages of the article)')
            ->addOption('changed', null, InputOption::VALUE_NONE, 'Check only new and changed pages, plus some of the others in turn (like the cronjob)')
            ->addOption('max-seconds', null, InputOption::VALUE_REQUIRED, 'Time budget in seconds for the run over all pages (0 = unlimited)', '0');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = $this->getStyle($input, $output);

        $problem = Run::originProblem();
        if ($problem !== null) {
            $io->error($problem);

            return self::FAILURE;
        }

        $maxRaw = Value::string($input->getOption('max-seconds'));
        if (!ctype_digit($maxRaw)) {
            $io->error(rex_i18n::msg('seo_audit_command_err_number', 'max-seconds'));

            return self::FAILURE;
        }

        try {
            $articles = (array) $input->getOption('article');
            if ($articles !== []) {
                return $this->checkArticles($io, $articles, $input->getOption('clang'));
            }

            $result = Run::all((int) $maxRaw, static function (int $processed, int $remaining) use ($io): void {
                $io->writeln(rex_i18n::msg('seo_audit_command_progress', (string) $processed, (string) $remaining));
            }, (bool) $input->getOption('changed'));
        } catch (Throwable $e) {
            rex_logger::logException($e);
            $io->error(rex_i18n::msg('seo_audit_run_failed'));

            return self::FAILURE;
        }

        $io->success(rex_i18n::msg('seo_audit_run_summary', (string) $result['processed'], (string) $result['remaining'], (string) $result['pruned']));
        if ($result['siteSkipped']) {
            $io->note(rex_i18n::msg('seo_audit_run_site_skipped'));
        } elseif (!$result['site']) {
            $io->warning(rex_i18n::msg('seo_audit_command_site_failed'));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** @param array<mixed> $articles */
    private function checkArticles(SymfonyStyle $io, array $articles, mixed $clangOption): int
    {
        $clangs = [];
        $only = Value::string($clangOption);
        if ($only !== '') {
            if (!ctype_digit($only) || rex_clang::get((int) $only) === null) {
                $io->error(rex_i18n::msg('seo_audit_command_err_clang', $only));

                return self::FAILURE;
            }
            $clangs = [(int) $only];
        }

        $refs = [];
        foreach ($articles as $raw) {
            $number = Value::string($raw);
            if (!ctype_digit($number) || (int) $number <= 0) {
                $io->error(rex_i18n::msg('seo_audit_command_err_number', 'article'));

                return self::FAILURE;
            }
            $id = (int) $number;
            $found = false;
            foreach ($clangs !== [] ? $clangs : rex_clang::getAllIds() as $clang) {
                $article = rex_article::get($id, $clang);
                if ($article !== null) {
                    $refs[] = new PageRef(PageRef::TYPE_ARTICLE, $id, $clang, (string) $article->getName());
                    $found = true;
                }
            }
            if (!$found) {
                $io->error(rex_i18n::msg('seo_audit_command_err_article', (string) $id));

                return self::FAILURE;
            }
        }

        $result = Run::pages($refs, static function (PageRef $ref, bool $ok) use ($io): void {
            $io->writeln(rex_i18n::msg($ok ? 'seo_audit_command_page_ok' : 'seo_audit_command_page_failed', (string) $ref->id, (string) $ref->clang, $ref->label));
        });

        $summary = rex_i18n::msg('seo_audit_command_pages_summary', (string) $result['processed'], (string) $result['failed']);
        if ($result['failed'] > 0) {
            $io->error($summary);

            return self::FAILURE;
        }
        $io->success($summary);

        return self::SUCCESS;
    }
}
