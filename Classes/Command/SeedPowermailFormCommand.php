<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Set\SetRegistry;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use Webconsulting\WebconNewsletter\Signup\Powermail\FormSeeder;
use Webconsulting\WebconNewsletter\Support\Cast;

#[AsCommand('newsletter:powermail:seed', 'Create a page with a sample Powermail form that signs up for the newsletter.')]
final class SeedPowermailFormCommand extends Command
{
    private const string SET = 'webconsulting/webcon-newsletter-powermail';

    public function __construct(
        private readonly SiteFinder $siteFinder,
        private readonly SetRegistry $setRegistry,
        private readonly ?FormSeeder $seeder = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('site', null, InputOption::VALUE_REQUIRED, 'Identifier of the site')
            ->addOption('allow-production', null, InputOption::VALUE_NONE, 'Run in the Production context too');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (Environment::getContext()->isProduction() && $input->getOption('allow-production') !== true) {
            $io->error('This is a production installation. Run the command with --allow-production if you want the form here.');

            return self::FAILURE;
        }
        if ($this->seeder === null || !ExtensionManagementUtility::isLoaded('powermail')) {
            $io->error('Powermail is not installed.');

            return self::FAILURE;
        }
        try {
            $site = $this->siteFinder->getSiteByIdentifier(Cast::string($input->getOption('site')));
        } catch (SiteNotFoundException) {
            $io->error('Name a site with --site=<identifier>. There are: ' . implode(', ', array_keys($this->siteFinder->getAllSites())));

            return self::FAILURE;
        }
        if (!in_array(self::SET, array_column($this->setRegistry->getSets(...$site->getSets()), 'name'), true)) {
            $io->error('Add the set "' . self::SET . '" to the site first. Without it there is no consent text and the form collects no sign-ups.');

            return self::FAILURE;
        }
        Bootstrap::initializeBackendAuthentication();
        $result = $this->seeder->seed($site);
        $io->writeln(sprintf($result['created'] ? 'Created page %d with the form: %s' : 'Page %d exists, nothing was changed: %s', $result['page'], FormSeeder::SLUG));

        return self::SUCCESS;
    }
}
