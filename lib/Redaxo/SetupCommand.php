<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_category;
use rex_console_command;
use rex_i18n;
use rex_logger;
use SeoAudit\Core\Value;
use SeoAudit\Redaxo\Setup\Actions;
use SeoAudit\Redaxo\Setup\Answers;
use SeoAudit\Redaxo\Setup\ApplyInput;
use SeoAudit\Redaxo\Setup\Checklist;
use SeoAudit\Redaxo\Setup\RoleSetup;
use SeoAudit\Redaxo\Setup\Row;
use SeoAudit\Redaxo\Setup\Rules;
use SeoAudit\Redaxo\Setup\State;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

/** seo_audit:setup: richtet das Addon ohne Rückfragen ein oder zeigt mit --dry-run nur, was fehlt. */
final class SetupCommand extends rex_console_command
{
    protected function configure(): void
    {
        $this
            ->setName('seo_audit:setup')
            ->setDescription('Sets up the addon without questions (nightly run, keywords, protected categories) and checks the pages.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only show the checklist; exit code 1 if something is missing')
            ->addOption('no-cron', null, InputOption::VALUE_NONE, 'Do not create the nightly run')
            ->addOption('no-import', null, InputOption::VALUE_NONE, 'Do not import keywords from SEO-CheckUp')
            ->addOption('no-check', null, InputOption::VALUE_NONE, 'Do not check the pages afterwards')
            ->addOption('protected', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'ID of a category behind a login (can be repeated)')
            ->addOption('role', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'ID of a role that gets the permission seo_audit[] (can be repeated)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = $this->getStyle($input, $output);
        $noCron = (bool) $input->getOption('no-cron');

        $protected = $this->ids($io, $input->getOption('protected'), 'protected', static fn (int $id): bool => rex_category::get($id) !== null, 'seo_audit_setup_command_category');
        $roles = $this->ids($io, $input->getOption('role'), 'role', RoleSetup::exists(...), 'seo_audit_setup_command_role');
        if ($protected === null || $roles === null) {
            return self::FAILURE;
        }

        $rows = $this->probe(Checklist::rows());
        $this->show($io, $rows);
        if ($input->getOption('dry-run')) {
            $io->note(rex_i18n::rawMsg('seo_audit_setup_command_dry'));

            return $this->finish($io, $rows, $noCron);
        }

        $open = [];
        $suggested = [];
        foreach ($rows as $row) {
            $open[$row->key] = $row->state === State::Open;
            if ($row->key === 'protected' && $row->state === State::Question) {
                $suggested = $row->data['suggested'] ?? [];
            }
        }
        // Vorgaben wie beim Knopf. Ohne Angabe und ohne Fund in YCom bleibt die Frage nach geschützten Bereichen offen.
        // Angegebene Kategorien ergänzen die eingetragenen.
        $categories = $protected !== [] ? array_values(array_unique([...Settings::idList('restricted_categories'), ...$protected])) : ($suggested !== [] ? $suggested : null);
        $grantable = array_column(RoleSetup::missing(), 'id');
        foreach (array_diff($roles, $grantable) as $id) {
            $io->note(rex_i18n::rawMsg('seo_audit_setup_command_role_skipped', (string) $id));
        }
        $result = Actions::apply(new ApplyInput(
            cron: !$noCron && ($open['cron'] ?? false),
            import: !$input->getOption('no-import') && ($open['import'] ?? false),
            protected: $categories,
            roles: array_values(array_intersect($roles, $grantable)),
            remember: false,
        ));
        foreach ($result['errors'] as $error) {
            $io->error($error);
        }

        $failed = $result['errors'] !== [];
        if ($result['reachable']) {
            Answers::finish();
            if (!$input->getOption('no-check')) {
                $failed = !$this->check($io) || $failed;
            }
        }

        $rows = $this->probe(Checklist::rows());
        $this->show($io, $rows);

        return max($this->finish($io, $rows, $noCron), $failed ? self::FAILURE : self::SUCCESS);
    }

    /** Prüft neue und geänderte Seiten, bei der ersten Einrichtung also alle. */
    private function check(SymfonyStyle $io): bool
    {
        $problem = Run::originProblem();
        if ($problem !== null) {
            $io->error($problem);

            return false;
        }
        try {
            $result = Run::all(0, static function (int $processed, int $remaining) use ($io): void {
                $io->writeln(rex_i18n::rawMsg('seo_audit_command_progress', (string) $processed, (string) $remaining));
            }, true);
        } catch (Throwable $e) {
            rex_logger::logException($e);
            $io->error(rex_i18n::rawMsg('seo_audit_run_failed'));

            return false;
        }
        $io->writeln(rex_i18n::rawMsg('seo_audit_run_summary', (string) $result['processed'], (string) $result['remaining'], (string) $result['pruned']));
        if (!$result['site'] && !$result['siteSkipped']) {
            $io->warning(rex_i18n::rawMsg('seo_audit_command_site_failed'));

            return false;
        }

        return $result['remaining'] === 0;
    }

    /**
     * Holt die Testabrufe nach.
     *
     * @param list<Row> $rows
     *
     * @return list<Row>
     */
    private function probe(array $rows): array
    {
        return array_map(static fn (Row $row): Row => match (true) {
            !($row->data['probe'] ?? false) => $row,
            $row->key === 'site' => Checklist::probeSite($row->data['site'] ?? ''),
            default => Checklist::probeServer(),
        }, $rows);
    }

    /** @param list<Row> $rows */
    private function show(SymfonyStyle $io, array $rows): void
    {
        $lines = [];
        foreach ($rows as $row) {
            $state = rex_i18n::rawMsg('seo_audit_setup_state_' . $row->state->value);
            $text = $row->text;
            if ($row->key === 'role') {
                $text .= ' (--role=' . ($row->data['id'] ?? 0) . ')';
            }
            if ($row->key === 'protected' && $row->state === State::Question) {
                $suggested = array_map(static fn (int $id): string => (rex_category::get($id)?->getName() ?? '#' . $id) . ' (' . $id . ')', $row->data['suggested'] ?? []);
                $singles = $row->data['singles'] ?? 0;
                $text .= ($suggested !== [] ? "\n" . rex_i18n::rawMsg('seo_audit_setup_protected_found', implode(', ', $suggested)) : '')
                    . ($singles > 0 ? "\n" . rex_i18n::rawMsg(Display::plural($singles, 'seo_audit_setup_protected_singles'), (string) $singles) : '');
            }
            if (isset($row->data['command'])) {
                $text .= "\n" . $row->data['command'];
            }
            $lines[] = [$state . ($row->declined ? ' (' . rex_i18n::rawMsg('seo_audit_setup_declined') . ')' : ''), $text];
        }
        $io->table([], $lines);
    }

    /** @param list<Row> $rows */
    private function finish(SymfonyStyle $io, array $rows, bool $noCron): int
    {
        $code = Rules::exitCode($rows, $noCron);
        if ($code === 0) {
            $io->success(rex_i18n::rawMsg('seo_audit_setup_command_ok'));
        } else {
            $io->warning(rex_i18n::rawMsg('seo_audit_setup_command_problem'));
        }

        return $code;
    }

    /**
     * @param mixed               $values Wert einer Option, die sich wiederholen lässt
     * @param callable(int): bool $exists
     *
     * @return ?list<int> null nach einer Fehlermeldung
     */
    private function ids(SymfonyStyle $io, mixed $values, string $option, callable $exists, string $unknown): ?array
    {
        $ids = [];
        foreach (is_array($values) ? $values : [] as $raw) {
            $value = Value::string($raw);
            if (!ctype_digit($value) || (int) $value <= 0) {
                $io->error(rex_i18n::rawMsg('seo_audit_command_err_number', $option));

                return null;
            }
            if (!$exists((int) $value)) {
                $io->error(rex_i18n::rawMsg($unknown, (string) $value));

                return null;
            }
            $ids[] = (int) $value;
        }

        return array_values(array_unique($ids));
    }
}
