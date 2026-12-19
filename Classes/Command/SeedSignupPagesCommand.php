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
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Configuration\SettingsFile;
use Webconsulting\WebconNewsletter\Domain\Exception\NewsletterException;
use Webconsulting\WebconNewsletter\Signup\Page\PageBlueprint;
use Webconsulting\WebconNewsletter\Signup\Page\PageSeeder;
use Webconsulting\WebconNewsletter\Support\Cast;

#[AsCommand('newsletter:pages:seed', 'Create the seven status pages of the newsletter sign-up, in every language of the site.')]
final class SeedSignupPagesCommand extends Command
{
    public function __construct(
        private readonly SiteFinder $siteFinder,
        private readonly PageSeeder $seeder,
        private readonly PageBlueprint $blueprint,
        private readonly MasterDataFactory $masterDataFactory,
        private readonly SettingsFile $settingsFile,
        private readonly TcaSchemaFactory $schemaFactory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('site', null, InputOption::VALUE_REQUIRED, 'Identifier of the site')
            ->addOption('articles-page', null, InputOption::VALUE_REQUIRED, 'Uid of the page with the latest articles. Default: the home page')
            ->addOption('contact-page', null, InputOption::VALUE_REQUIRED, 'Uid of the page behind "Write to us". Default: the e-mail address or the imprint of the master data')
            ->addOption('profile-page', null, InputOption::VALUE_REQUIRED, 'Uid of the page where members edit their profile')
            ->addOption('repair-properties', null, InputOption::VALUE_NONE, 'Only set the page properties again that keep the pages out of menus and search engines')
            ->addOption('print-settings', null, InputOption::VALUE_NONE, 'Print the lines for settings.yaml instead of writing them')
            ->addOption('allow-production', null, InputOption::VALUE_NONE, 'Run in the Production context too');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (Environment::getContext()->isProduction() && $input->getOption('allow-production') !== true) {
            $io->error('This is a production installation. Run the command with --allow-production if you want the pages here.');

            return self::FAILURE;
        }
        try {
            $site = $this->siteFinder->getSiteByIdentifier(Cast::string($input->getOption('site')));
        } catch (SiteNotFoundException) {
            $io->error('Name a site with --site=<identifier>. There are: ' . implode(', ', array_keys($this->siteFinder->getAllSites())));

            return self::FAILURE;
        }
        Bootstrap::initializeBackendAuthentication();
        if ($input->getOption('repair-properties') === true) {
            $io->success(sprintf('Properties set on %d pages and translations.', $this->seeder->repairProperties($site)));

            return self::SUCCESS;
        }
        $missing = array_filter($this->blueprint->contentTypes(), fn(string $type): bool => !$this->schemaFactory->has('tt_content.' . $type));
        if ($missing !== []) {
            $io->error('The pages are made of content elements of Desiderio. Missing: ' . implode(', ', $missing) . '. Without pages the sign-up ends on plain answers of the extension.');

            return self::FAILURE;
        }

        $result = $this->seeder->seed($site, $this->links($site, $input));
        $io->listing(array_map(static fn(int $uid, string $status): string => $status . ': ' . $uid, $result['pages'], array_keys($result['pages'])));
        $io->writeln($result['created'] === [] ? 'All pages exist. Nothing was created.' : 'Created: ' . implode(', ', $result['created']));
        $this->writeSettings($io, $site, $result['pages'], $input->getOption('print-settings') === true);

        return self::SUCCESS;
    }

    /**
     * @return array<string, string>
     */
    private function links(Site $site, InputInterface $input): array
    {
        $page = static function (mixed $uid): string {
            $uid = Cast::int($uid);

            return $uid > 0 ? 't3://page?uid=' . $uid : '';
        };
        $masterData = $this->masterDataFactory->forSite($site);
        $email = $masterData->company->email;

        return [
            'articles' => $page($input->getOption('articles-page')) ?: $page($site->getRootPageId()),
            'contact' => $page($input->getOption('contact-page')) ?: ($email !== '' ? 'mailto:' . $email : $page($masterData->legal->imprintPid)),
            'profile' => $page($input->getOption('profile-page')),
        ];
    }

    /**
     * @param array<string, int> $pages
     */
    private function writeSettings(SymfonyStyle $io, Site $site, array $pages, bool $print): void
    {
        $signup = $this->masterDataFactory->forSite($site)->signup;
        $values = [];
        foreach ($pages as $status => $uid) {
            if (($signup->pages[$status] ?? 0) === 0) {
                $values['newsletter.signup.pages.' . $status] = $uid;
            }
        }
        if ($values === []) {
            return;
        }
        if (!$print) {
            try {
                $this->settingsFile->write($site, $values);
                $io->writeln('The pages are entered in the settings of the site.');

                return;
            } catch (NewsletterException $error) {
                $io->warning($error->getMessage());
            }
        }
        $io->writeln(['Lines for settings.yaml of the site:', '']);
        foreach ($values as $key => $uid) {
            $io->writeln($key . ': ' . $uid);
        }
    }
}
