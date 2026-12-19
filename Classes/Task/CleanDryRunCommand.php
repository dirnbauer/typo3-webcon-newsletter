<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Task;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Site\SiteFinder;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportName;
use Webconsulting\WebconNewsletter\Support\Cast;
use Webconsulting\WebconNewsletter\Transport\DryRunTransport;

/**
 * Removes issues that only ever went through the dry run, with their items and log, and the lists
 * made in it. An issue that Brevo has is never touched, nor a draft that was not handed over or tested.
 */
#[AsCommand('webcon-newsletter:clean-dry-run', 'Deletes old newsletter issues of the dry run with their items, log and lists.')]
class CleanDryRunCommand extends Command
{
    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly SiteFinder $siteFinder,
        private readonly Registry $registry,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('days', null, InputOption::VALUE_REQUIRED, 'Delete issues not changed for this many days', '30');
        $this->addOption('site', null, InputOption::VALUE_REQUIRED, 'Only this site');
        $this->addOption('execute', null, InputOption::VALUE_NONE, 'Delete. Without it the command only counts');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $days = Cast::int($input->getOption('days'), -1);
        if ($days < 0) {
            $io->error('--days must be a number, 0 or more.');

            return Command::INVALID;
        }
        $site = Cast::string($input->getOption('site'));
        $uids = $this->issues(time() - $days * 86400, $site);
        if (!Cast::bool($input->getOption('execute'))) {
            $io->writeln(sprintf('%d dry-run issue(s) would be deleted. Add --execute to delete them.', count($uids)));

            return Command::SUCCESS;
        }
        foreach (array_chunk($uids, 500) as $chunk) {
            foreach (['tx_webconnewsletter_item' => 'issue', 'tx_webconnewsletter_log' => 'issue', 'tx_webconnewsletter_issue' => 'uid'] as $table => $column) {
                $query = $this->connectionPool->getQueryBuilderForTable($table);
                $query->delete($table)
                    ->where($query->expr()->in($column, $query->createNamedParameter($chunk, Connection::PARAM_INT_ARRAY)))
                    ->executeStatement();
            }
        }
        foreach (array_keys($this->siteFinder->getAllSites()) as $identifier) {
            if ($site === '' || $site === (string)$identifier) {
                DryRunTransport::forgetLists($this->registry, (string)$identifier);
            }
        }
        $io->writeln(sprintf('%d dry-run issue(s) deleted.', count($uids)));

        return Command::SUCCESS;
    }

    /**
     * @return list<int>
     */
    private function issues(int $before, string $site): array
    {
        $query = $this->connectionPool->getQueryBuilderForTable('tx_webconnewsletter_issue');
        $query->getRestrictions()->removeAll();
        $query->select('uid')
            ->from('tx_webconnewsletter_issue')
            ->where(
                $query->expr()->eq('transport', $query->createNamedParameter(TransportName::DryRun->value)),
                $query->expr()->lte('tstamp', $query->createNamedParameter($before, Connection::PARAM_INT)),
            );
        if ($site !== '') {
            $query->andWhere($query->expr()->eq('site_identifier', $query->createNamedParameter($site)));
        }

        return array_map(Cast::int(...), $query->executeQuery()->fetchFirstColumn());
    }
}
