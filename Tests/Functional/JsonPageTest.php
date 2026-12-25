<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Tests\Functional;

use Mabolek\JsonPage\Collection\RenderedFieldCollection;
use Mabolek\JsonPage\Output\DataBuilder;
use Mabolek\JsonPage\Output\PageMetadata;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Extbase\Domain\Model\Category;
use TYPO3\CMS\Fluid\Core\Rendering\RenderingContextFactory;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\Page\CacheHashCalculator;
use TYPO3Fluid\Fluid\View\TemplateView;

final class JsonPageTest extends AbstractJsonPageTestCase
{
    #[Test]
    public function returnsRecordsByTable(): void
    {
        $response = $this->request(self::JSON_URL);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('private, no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame(
            [
                'tt_content' => [
                    1 => ['uid' => 1, '_type' => 'text', 'header' => 'A <b> & "B" æøå', 'subheader' => '', 'bodytext' => '<p>Body / one</p>'],
                ],
            ],
            $this->decode($response)['records'],
        );
    }

    #[Test]
    public function returnsTranslatedRecordsWithUidOfTranslation(): void
    {
        $data = $this->decode($this->request('https://example.com/de/?type=1766580'));
        self::assertSame('Übersetzt', $data['records']['tt_content'][4]['header']);
        self::assertSame([4], array_keys($data['records']['tt_content']));
        self::assertSame(4, $data['structure'][0]['children'][0]['uid']);
        self::assertSame('https://example.com/de/?type=1766581', $data['$schema']);
    }

    #[Test]
    public function structureOfContentAreasUsesUidOfTranslation(): void
    {
        $this->setUpTypoScript(self::PAGEVIEW);
        $data = $this->decode($this->request('https://example.com/de/?type=1766580'));
        $nodes = array_column($data['structure'][0]['children'], null, 'uid');
        self::assertArrayHasKey(4, $nodes);
        self::assertArrayNotHasKey(1, $nodes);
        self::assertSame(['header', 'subheader', 'bodytext'], $nodes[4]['fields']);
        self::assertSame('main', $nodes[4]['contentArea']['identifier']);
    }

    #[Test]
    public function structureShowsNestingAndContentAreas(): void
    {
        $this->setUpTypoScript(self::PAGEVIEW);
        $data = $this->decode($this->request(self::JSON_URL));

        self::assertSame(
            [
                [
                    'table' => 'pages',
                    'uid' => 1,
                    'type' => '1',
                    'fields' => ['title'],
                    'children' => [
                        [
                            'table' => 'tt_content',
                            'uid' => 5,
                            'type' => 'shortcut',
                            'contentArea' => ['identifier' => 'sidebar', 'colPos' => 1],
                            'fields' => [],
                            'children' => [
                                ['table' => 'tt_content', 'uid' => 3, 'type' => 'text', 'fields' => ['header', 'subheader', 'bodytext'], 'children' => []],
                            ],
                        ],
                        [
                            'table' => 'tt_content',
                            'uid' => 1,
                            'type' => 'text',
                            'contentArea' => ['identifier' => 'main', 'colPos' => 0],
                            'fields' => ['header', 'subheader', 'bodytext'],
                            'children' => [],
                        ],
                    ],
                ],
            ],
            $data['structure'],
        );
        self::assertSame(['pages', 'tt_content'], array_keys($data['records']));
        self::assertSame(['uid' => 1, '_type' => '1', 'title' => 'Root'], $data['records']['pages'][1]);
    }

    #[Test]
    public function structureShowsNestingWithoutContentAreas(): void
    {
        $this->setUpTypoScript('page.10.select.where = {#colPos}=1');
        $structure = $this->decode($this->request(self::JSON_URL))['structure'];
        self::assertSame('pages', $structure[0]['table']);
        self::assertSame(5, $structure[0]['children'][0]['uid']);
        self::assertSame(3, $structure[0]['children'][0]['children'][0]['uid']);
    }

    #[Test]
    public function layoutShowsGridAndRecords(): void
    {
        $this->setUpTypoScript(self::PAGEVIEW);
        self::assertSame(
            [
                'identifier' => 'pagets__Default',
                'title' => 'Two columns',
                'contentAreas' => [
                    [
                        'identifier' => 'sidebar', 'name' => 'Sidebar', 'colPos' => 1,
                        'row' => 1, 'column' => 1, 'rowSpan' => 2, 'columnSpan' => 1,
                        'records' => [['table' => 'tt_content', 'uid' => 5]],
                    ],
                    [
                        'identifier' => 'stage', 'name' => 'Stage', 'colPos' => 3,
                        'row' => 1, 'column' => 2, 'rowSpan' => 1, 'columnSpan' => 2,
                        'records' => [],
                    ],
                    [
                        'identifier' => 'main', 'name' => 'Normal', 'colPos' => 0,
                        'row' => 2, 'column' => 3, 'rowSpan' => 1, 'columnSpan' => 1,
                        'records' => [['table' => 'tt_content', 'uid' => 1]],
                    ],
                ],
            ],
            $this->decode($this->request(self::JSON_URL))['layout'],
        );
    }

    #[Test]
    public function contentAreaIsInferredFromLayoutIfTheTemplateDoesNotTell(): void
    {
        $this->setUpTypoScript('page.10.select.where = {#colPos} IN (0,1)');
        $data = $this->decode($this->request(self::JSON_URL));
        [$text, $shortcut] = $data['structure'][0]['children'];
        self::assertSame(['identifier' => 'main', 'colPos' => 0], $text['contentArea']);
        self::assertSame(['identifier' => 'sidebar', 'colPos' => 1], $shortcut['contentArea']);
        // Content inside other content does not belong to the content area with the same colPos
        self::assertArrayNotHasKey('contentArea', $shortcut['children'][0]);
        self::assertSame([[['table' => 'tt_content', 'uid' => 5]], [], [['table' => 'tt_content', 'uid' => 1]]], array_column($data['layout']['contentAreas'], 'records'));
    }

    #[Test]
    public function contentAreaIsInferredForTranslatedPage(): void
    {
        $data = $this->decode($this->request('https://example.com/de/?type=1766580'));
        self::assertSame([['table' => 'tt_content', 'uid' => 4]], $data['layout']['contentAreas'][2]['records']);
    }

    #[Test]
    public function contentAreaIsInferredIfTheTemplateLoopsOverRecords(): void
    {
        $this->setUpTypoScript('@import "EXT:json_page/Tests/Functional/Fixtures/recordLoop.typoscript"');
        $node = $this->decode($this->request(self::JSON_URL))['structure'][0]['children'][0];
        self::assertSame(1, $node['uid']);
        self::assertSame(['identifier' => 'main', 'colPos' => 0], $node['contentArea']);
    }

    #[Test]
    public function contentAreaIsNotInferredForContentFromAnotherPage(): void
    {
        $this->setUpTypoScript('page.10.select.pidInList = 2');
        $data = $this->decode($this->request(self::JSON_URL));
        self::assertSame(3, $data['structure'][0]['children'][0]['uid']);
        self::assertArrayNotHasKey('contentArea', $data['structure'][0]['children'][0]);
        self::assertSame([[], [], []], array_column($data['layout']['contentAreas'], 'records'));
    }

    #[Test]
    public function contentAreaNamedByTheTemplateIsUsedForContentFromAnotherPage(): void
    {
        // The storage page has no content in the sidebar, so it shows the sidebar of the root page
        $this->setUpTypoScript(self::PAGEVIEW);
        $this->getConnectionPool()->getConnectionForTable('pages')
            ->update('pages', ['backend_layout' => 'pagets__Default'], ['uid' => 2]);
        $data = $this->decode($this->request('https://example.com/storage?type=1766580'));

        self::assertSame(2, $data['structure'][0]['uid']);
        self::assertSame(5, $data['structure'][0]['children'][0]['uid']);
        self::assertSame(['identifier' => 'sidebar', 'colPos' => 1], $data['structure'][0]['children'][0]['contentArea']);
        self::assertSame([['table' => 'tt_content', 'uid' => 5]], $data['layout']['contentAreas'][0]['records']);
    }

    #[Test]
    public function layoutIsMissingIfThePageHasNone(): void
    {
        $this->setBackendLayout('-1');
        $data = $this->decode($this->request(self::JSON_URL));
        self::assertArrayNotHasKey('layout', $data);
        self::assertArrayNotHasKey('contentArea', $data['structure'][0]['children'][0]);
    }

    #[Test]
    public function defaultLayoutIsUsedIfNoneIsSelected(): void
    {
        $this->setBackendLayout('');
        $data = $this->decode($this->request(self::JSON_URL));
        self::assertSame('default', $data['layout']['identifier']);
        self::assertSame([['table' => 'tt_content', 'uid' => 1]], $data['layout']['contentAreas'][0]['records']);
    }

    #[Test]
    public function layoutRecordIsUsedAndFlushesJson(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('backend_layout');
        $config = "backend_layout.rows.1.columns.1 {\nname = %s\ncolPos = 0\nidentifier = content\n}";
        $connection->insert('backend_layout', ['uid' => 8, 'pid' => 2, 'title' => 'Record', 'config' => sprintf($config, 'Before')]);
        $this->setBackendLayout('8');
        self::assertSame('Before', $this->decode($this->request(self::JSON_URL))['layout']['contentAreas'][0]['name']);

        $connection->update('backend_layout', ['config' => sprintf($config, 'After')], ['uid' => 8]);
        $this->get(CacheManager::class)->flushCachesInGroupByTags('pages', ['backend_layout_8']);
        self::assertSame('After', $this->decode($this->request(self::JSON_URL))['layout']['contentAreas'][0]['name']);
    }

    #[Test]
    public function recordRenderedTwiceIsListedAtBothPositions(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tt_content')
            ->update('tt_content', ['records' => 'tt_content_1'], ['uid' => 5]);
        $this->setUpTypoScript(self::PAGEVIEW);
        $data = $this->decode($this->request(self::JSON_URL));
        $children = $data['structure'][0]['children'];
        self::assertSame([5, 1], array_column($children, 'uid'));
        self::assertSame([1], array_column($children[0]['children'], 'uid'));
        self::assertCount(1, $data['records']['tt_content']);
    }

    #[Test]
    public function uncachedObjectsKeepTheirPositionInTheStructure(): void
    {
        $this->setUpTypoScript('@import "EXT:json_page/Tests/Functional/Fixtures/uncachedInContent.typoscript"');
        $structure = $this->decode($this->request(self::JSON_URL))['structure'];
        self::assertCount(1, $structure);
        self::assertSame('pages', $structure[0]['table']);
        self::assertSame(1, $structure[0]['children'][0]['uid']);
        self::assertSame(['header'], $structure[0]['children'][0]['fields']);
    }

    #[Test]
    public function schemaDescribesOnlyRenderedTablesAndFields(): void
    {
        $this->setUpTypoScript(self::PAGEVIEW);
        $data = $this->decode($this->request(self::JSON_URL));
        $response = $this->request($data['$schema']);
        $schema = $this->decode($response);

        self::assertSame('application/schema+json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame(['pages', 'tt_content'], array_keys($schema['properties']['records']['properties']));
        self::assertSame(['record.pages', 'record.tt_content', 'node', 'layout', 'layoutArea'], array_keys($schema['$defs']));
        $properties = $schema['$defs']['record.tt_content']['properties'];
        self::assertSame(['uid', '_type', 'header', 'subheader', 'bodytext'], array_keys($properties));
        self::assertSame(['title' => 'Header', 'type' => 'string'], $properties['header']);
        self::assertSame('text/html', $properties['bodytext']['contentMediaType']);
        self::assertSame('Page Content', $schema['$defs']['record.tt_content']['title']);
    }

    #[Test]
    public function schemaIsCachedAndFlushedWithThePage(): void
    {
        $this->request(self::SCHEMA_URL);
        $connection = $this->getConnectionPool()->getConnectionForTable('tt_content');
        $connection->update('tt_content', ['hidden' => 1], ['uid' => 1]);
        self::assertStringContainsString('bodytext', (string)$this->request(self::SCHEMA_URL)->getBody());

        $this->get(CacheManager::class)->flushCachesInGroupByTags('pages', ['pageId_1']);
        self::assertStringNotContainsString('bodytext', (string)$this->request(self::SCHEMA_URL)->getBody());
    }

    #[Test]
    public function pageWithoutFieldsReturnsEmptyObjects(): void
    {
        $this->setUpTypoScript('page.10 >');
        $body = (string)$this->request(self::JSON_URL)->getBody();
        self::assertStringContainsString('"records":{},', $body);
        self::assertStringContainsString('"structure":[]', $body);
        self::assertStringContainsString('"properties":{},', (string)$this->request(self::SCHEMA_URL)->getBody());
    }

    #[Test]
    public function extbaseModelsAreCollectedInsideTheSurroundingRecord(): void
    {
        $category = new Category();
        $category->_setProperty('uid', 7);
        $category->setTitle('News');

        $collection = new RenderedFieldCollection();
        $request = (new ServerRequest('https://example.com/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute(RenderedFieldCollection::REQUEST_ATTRIBUTE, $collection);
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $plugin = $this->get(ContentObjectRenderer::class);
        $plugin->setRequest($request);
        $plugin->start(['uid' => 9], 'tt_content');

        $context = $this->get(RenderingContextFactory::class)->create([], $request->withAttribute('currentContentObject', $plugin));
        $context->getTemplatePaths()->setTemplateSource("{category -> f:render.text(field: 'title')}");
        $view = new TemplateView($context);
        $view->assign('category', $category);
        self::assertSame('News', (string)$view->render());

        $data = json_decode(json_encode((new DataBuilder())->build($collection, new PageMetadata(1, '/', 'en', 'Root'), null, '')), true);
        self::assertSame(['sys_category' => [7 => ['uid' => 7, 'title' => 'News']]], $data['records']);
        self::assertSame('tt_content', $data['structure'][0]['table']);
        self::assertSame('sys_category', $data['structure'][0]['children'][0]['table']);
    }

    #[Test]
    public function collectsFieldsWhenThePageIsAlreadyCachedAndLeavesThePageUntouched(): void
    {
        $before = (string)$this->request('https://example.com/')->getBody();
        self::assertStringContainsString('<p>Body / one</p>', $before);
        self::assertCount(1, $this->decode($this->request(self::JSON_URL))['records']);
        self::assertSame($before, (string)$this->request('https://example.com/')->getBody());
        self::assertStringStartsWith('<!DOCTYPE html>', $before);
    }

    #[Test]
    public function jsonIsCachedUntilThePageCacheIsFlushed(): void
    {
        $this->request(self::JSON_URL);
        $this->changeHeader(1, 'Changed');
        self::assertStringNotContainsString('Changed', (string)$this->request(self::JSON_URL)->getBody());

        $this->get(CacheManager::class)->flushCachesInGroup('pages');
        self::assertStringContainsString('Changed', (string)$this->request(self::JSON_URL)->getBody());
    }

    #[Test]
    public function jsonIsFlushedByThePageTag(): void
    {
        $this->request(self::JSON_URL);
        $this->changeHeader(1, 'Changed');
        $this->get(CacheManager::class)->flushCachesInGroupByTags('pages', ['pageId_1']);
        self::assertStringContainsString('Changed', (string)$this->request(self::JSON_URL)->getBody());
    }

    #[Test]
    public function jsonIsFlushedByTagOfContentFromAnotherPage(): void
    {
        $this->setUpTypoScript('page.10.select.pidInList = 2');
        self::assertStringContainsString('Other page', (string)$this->request(self::JSON_URL)->getBody());
        $this->changeHeader(3, 'Changed');
        self::assertStringNotContainsString('Changed', (string)$this->request(self::JSON_URL)->getBody());

        $this->get(CacheManager::class)->flushCachesInGroupByTags('pages', ['tt_content_3']);
        self::assertStringContainsString('Changed', (string)$this->request(self::JSON_URL)->getBody());
    }

    #[Test]
    public function jsonIsNotCachedIfDisabledInSettings(): void
    {
        $this->request(self::JSON_URL);
        $this->writeSite(['jsonPage' => ['cache' => false]]);
        $this->assertNotCached();
    }

    #[Test]
    public function jsonIsNotCachedIfFieldsAreRenderedInUncachedObjects(): void
    {
        $this->setUpTypoScript('@import "EXT:json_page/Tests/Functional/Fixtures/uncached.typoscript"');
        self::assertSame('Root', $this->decode($this->request(self::JSON_URL))['records']['pages'][1]['title']);
        $this->assertNotCached();
    }

    #[Test]
    public function jsonIsNotCachedIfThePageIsNotCacheable(): void
    {
        $this->setUpTypoScript('page.config.no_cache = 1');
        $this->assertNotCached();
    }

    #[Test]
    public function returnsPageMetadata(): void
    {
        self::assertSame(
            ['uid' => 1, 'url' => 'https://example.com/', 'language' => 'en-US', 'title' => 'Root'],
            $this->decode($this->request(self::JSON_URL))['page'],
        );
        self::assertSame(
            ['uid' => 10, 'url' => 'https://example.com/de/', 'language' => 'de-DE', 'title' => 'Rot'],
            $this->decode($this->request('https://example.com/de/?type=1766580'))['page'],
        );
    }

    #[Test]
    public function pageTitleIsAvailableWithoutHtmlHead(): void
    {
        $this->setUpTypoScript('page.config.disableAllHeaderCode = 1');
        self::assertSame('Root', $this->decode($this->request(self::JSON_URL))['page']['title']);
    }

    #[Test]
    public function htmlPageLinksToJson(): void
    {
        $link = '<link rel="alternate" type="application/json" href="%s" />';
        foreach (['', '@import "EXT:json_page/Tests/Functional/Fixtures/uncachedText.typoscript"'] as $additionalSetup) {
            $this->setUpTypoScript($additionalSetup);
            // Rendered first, then from the page cache
            for ($i = 0; $i < 2; $i++) {
                $html = (string)$this->request('https://example.com/')->getBody();
                self::assertSame(1, substr_count($html, sprintf($link, 'https://example.com/?type=1766580')));
                self::assertLessThan(strpos($html, '</head>'), strpos($html, 'rel="alternate" type="application/json"'));
            }
        }
        $html = (string)$this->request('https://example.com/de/')->getBody();
        self::assertStringContainsString(sprintf($link, 'https://example.com/de/?type=1766580'), $html);
    }

    #[Test]
    public function linkToJsonCanBeDisabled(): void
    {
        $this->writeSite(['jsonPage' => ['alternateLink' => false]]);
        self::assertStringNotContainsString('application/json', (string)$this->request('https://example.com/')->getBody());
    }

    #[Test]
    public function publicUrlsDoNotRepeatTrackingParameters(): void
    {
        $body = (string)$this->request(self::JSON_URL . '&utm_source=mail')->getBody();
        self::assertStringNotContainsString('utm_source', $body);
        self::assertStringNotContainsString('utm_source', (string)$this->request('https://example.com/?utm_source=mail')->getBody());
    }

    #[Test]
    public function publicUrlsKeepVerifiedParameters(): void
    {
        $cHash = $this->get(CacheHashCalculator::class)->generateForParameters('&id=1&foo[bar]=1');
        $data = $this->decode($this->request(self::JSON_URL . '&foo[bar]=1&utm_source=mail&cHash=' . $cHash));
        parse_str((string)parse_url($data['$schema'], PHP_URL_QUERY), $parameters);
        self::assertEqualsCanonicalizing(['foo' => ['bar' => '1'], 'type' => '1766581', 'cHash' => $cHash], $parameters);
        self::assertSame(200, $this->request($data['$schema'])->getStatusCode());
    }

    #[Test]
    public function typeNumberCanBeChanged(): void
    {
        $this->writeSite(['jsonPage' => ['typeNum' => 99]]);
        self::assertArrayHasKey('records', $this->decode($this->request('https://example.com/?type=99')));
    }

    #[Test]
    public function routeEnhancerCanMapThePageType(): void
    {
        $this->writeSite([], [
            'PageTypeSuffix' => [
                'type' => 'PageType',
                'default' => '/',
                'index' => '',
                'map' => ['fields.json' => 1766580, 'fields.schema.json' => 1766581],
            ],
        ]);
        $data = $this->decode($this->request('https://example.com/fields.json'));
        self::assertArrayHasKey('tt_content', $data['records']);
        self::assertSame('https://example.com/fields.schema.json', $data['$schema']);
    }

    #[Test]
    public function siteWideClientCachingIsNotAppliedToJson(): void
    {
        $this->setUpTypoScript("config.sendCacheHeaders = 1\nconfig.sendCacheHeadersForSharedCaches = force");
        self::assertSame('private, no-store', $this->request(self::JSON_URL)->getHeaderLine('Cache-Control'));
    }

    #[Test]
    public function accessRestrictedPageIsNotExposed(): void
    {
        self::assertSame(403, $this->request('https://example.com/members?type=1766580')->getStatusCode());
    }

    #[Test]
    public function failingPageReturnsErrorThatIsNotCached(): void
    {
        $this->setUpTypoScript("page.config.additionalHeaders.10.header = X-Test: 1\npage.config.additionalHeaders.10.httpResponseCode = 503");
        $response = $this->request(self::JSON_URL);
        self::assertSame(500, $response->getStatusCode());
        self::assertArrayHasKey('error', json_decode((string)$response->getBody(), true));

        $this->setUpTypoScript();
        self::assertSame(200, $this->request(self::JSON_URL)->getStatusCode());
    }

    private function assertNotCached(): void
    {
        $this->request(self::JSON_URL);
        $this->changeHeader(1, 'Changed');
        self::assertStringContainsString('Changed', (string)$this->request(self::JSON_URL)->getBody());
    }
}
