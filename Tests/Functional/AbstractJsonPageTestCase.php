<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Tests\Functional;

use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

abstract class AbstractJsonPageTestCase extends FunctionalTestCase
{
    protected const JSON_URL = 'https://example.com/?type=1766580';
    protected const SCHEMA_URL = 'https://example.com/?type=1766581';
    protected const PAGEVIEW = '@import "EXT:json_page/Tests/Functional/Fixtures/pageview.typoscript"';

    protected array $coreExtensionsToLoad = ['fluid_styled_content'];

    protected array $testExtensionsToLoad = ['typo3conf/ext/json_page'];

    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'caching' => [
                'cacheConfigurations' => [
                    // The testing framework uses the NullBackend by default
                    'pages' => ['backend' => Typo3DatabaseBackend::class],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/pages.csv');
        $this->getConnectionPool()->getConnectionForTable('pages')
            ->update('pages', ['TSconfig' => file_get_contents(__DIR__ . '/Fixtures/backendLayout.tsconfig')], ['uid' => 1]);
        $this->setBackendLayout('pagets__Default');
        $this->writeSite();
        $this->setUpTypoScript();
    }

    protected function setBackendLayout(string $identifier): void
    {
        // DataHandler copies the value to translations, because the field has l10n_mode "exclude"
        foreach ([1, 10] as $uid) {
            $this->getConnectionPool()->getConnectionForTable('pages')
                ->update('pages', ['backend_layout' => $identifier], ['uid' => $uid]);
        }
    }

    protected function changeHeader(int $uid, string $header): void
    {
        // Bypasses DataHandler on purpose, so no caches are flushed
        $this->getConnectionPool()->getConnectionForTable('tt_content')
            ->update('tt_content', ['header' => $header], ['uid' => $uid]);
    }

    protected function setUpTypoScript(string $additionalSetup = ''): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('sys_template');
        $connection->truncate('sys_template');
        $connection->insert('sys_template', [
            'pid' => 1,
            'root' => 0,
            'clear' => 0,
            'config' => '@import "EXT:json_page/Tests/Functional/Fixtures/page.typoscript"' . "\n" . $additionalSetup,
        ]);
    }

    protected function writeSite(array $settings = [], array $routeEnhancers = []): void
    {
        $path = Environment::getConfigPath() . '/sites/main';
        @mkdir($path, 0777, true);
        file_put_contents($path . '/config.yaml', Yaml::dump([
            'rootPageId' => 1,
            'base' => 'https://example.com/',
            'dependencies' => ['typo3/fluid-styled-content', 'mabolek/json-page'],
            'languages' => [
                ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/', 'enabled' => true],
                ['languageId' => 1, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'base' => '/de/', 'enabled' => true, 'fallbackType' => 'strict'],
            ],
            'routeEnhancers' => $routeEnhancers,
            'settings' => $settings,
        ], 10));
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('typoscript')->flush();
    }

    protected function request(string $url): ResponseInterface
    {
        return $this->executeFrontendSubRequest(new InternalRequest($url));
    }

    /**
     * @return array<string, mixed>
     */
    protected function decode(ResponseInterface $response): array
    {
        return json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }
}
