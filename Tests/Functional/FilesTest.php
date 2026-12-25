<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Tests\Functional;

use Mabolek\JsonPage\Collection\RenderedFieldCollection;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;

/**
 * Requires ImageMagick.
 */
final class FilesTest extends AbstractJsonPageTestCase
{
    private const IMAGE_CONTENT = '@import "EXT:json_page/Tests/Functional/Fixtures/imageContent.typoscript"';

    protected function setUp(): void
    {
        // The testing framework uses GraphicsMagick by default
        $this->configurationToUseInTestInstance['GFX']['processor'] = 'ImageMagick';
        parent::setUp();
        $this->setUpTypoScript(self::IMAGE_CONTENT);
        $this->getConnectionPool()->getConnectionForTable('tt_content')->truncate('tt_content');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/files.csv');

        $path = Environment::getPublicPath() . '/fileadmin';
        @mkdir($path, 0777, true);
        $files = $this->getConnectionPool()->getConnectionForTable('sys_file');
        foreach (['hero.png', 'first.png', 'second.png', 'page.png', 'unused.png', 'film.mp4'] as $index => $name) {
            $isImage = str_ends_with($name, '.png');
            if ($isImage) {
                $image = imagecreatetruecolor(2000, 1000);
                imagefilledrectangle($image, 0, 0, 100 * $index, 500, 0xFF8700);
                imagepng($image, $path . '/' . $name);
            } else {
                file_put_contents($path . '/' . $name, 'video');
            }
            $files->insert('sys_file', [
                'uid' => $index + 1,
                'storage' => 1,
                'type' => $isImage ? 2 : 4,
                'identifier' => '/' . $name,
                'identifier_hash' => sha1('/' . $name),
                'folder_hash' => sha1('/'),
                'extension' => pathinfo($name, PATHINFO_EXTENSION),
                'mime_type' => $isImage ? 'image/png' : 'video/mp4',
                'name' => $name,
                'sha1' => sha1_file($path . '/' . $name),
                'size' => filesize($path . '/' . $name),
            ]);
            $files->insert('sys_file_metadata', [
                'file' => $index + 1,
                'width' => $isImage ? 2000 : 0,
                'height' => $isImage ? 1000 : 0,
            ]);
        }
    }

    #[Test]
    public function filesAreRecordsLinkedByReference(): void
    {
        // Rendered with new, then with compiled templates
        for ($i = 0; $i < 2; $i++) {
            $records = $this->decode($this->request(self::JSON_URL))['records'];
            self::assertSame([11], $records['tt_content'][11]['image']);
            self::assertSame([13, 14], $records['tt_content'][13]['image']);
            self::assertSame([15], $records['pages'][2]['media']);
            self::assertSame([11, 13, 14, 15], array_keys($records['sys_file_reference']));
            self::assertSame(1, $records['sys_file_reference'][11]['uid_local']);
            self::assertSame('Hero image', $records['sys_file_reference'][11]['alternative']);
            self::assertSame('Hero title', $records['sys_file_reference'][11]['title']);
            self::assertSame(['uid' => 1, '_type' => '2', 'name' => 'hero.png', 'mime_type' => 'image/png'], $records['sys_file'][1]);
            $this->get(CacheManager::class)->flushCachesInGroup('pages');
        }
    }

    #[Test]
    public function variantsAreTheFilesUsedInTheHtml(): void
    {
        $variants = $this->decode($this->request(self::JSON_URL))['records']['sys_file_reference'][11]['_variants'];
        $html = (string)$this->request('https://example.com/')->getBody();
        self::assertGreaterThan(1, count($variants));
        foreach ($variants as $variant) {
            self::assertStringContainsString($variant['url'], $html);
            self::assertStringNotContainsString('fileadmin/hero.png', $variant['url']);
            self::assertFileExists(Environment::getPublicPath() . '/' . ltrim($variant['url'], '/'));
        }
        // The only crop variant that is stored in the file reference
        self::assertSame(['xl'], array_column($variants, 'cropVariant'));
        $variantsByCrop = array_column($variants, null, 'cropVariant');
        self::assertSame(960, $variantsByCrop['xl']['width']);
        self::assertSame(640, $variantsByCrop['xl']['height']);
    }

    #[Test]
    public function filesAndFieldsThatAreNotRenderedAreLeftOut(): void
    {
        $body = (string)$this->request(self::JSON_URL)->getBody();
        self::assertStringContainsString('Image not rendered', $body);
        self::assertStringNotContainsString('unused.png', $body);
        self::assertStringNotContainsString('Unused', $body);
        self::assertStringNotContainsString('Not rendered', $body);
    }

    #[Test]
    public function originalFilesAreOnlyIncludedIfEnabled(): void
    {
        self::assertStringNotContainsString('_original', (string)$this->request(self::JSON_URL)->getBody());

        $this->writeSite(['jsonPage' => ['includeOriginalFiles' => true]]);
        $this->get(CacheManager::class)->flushCachesInGroup('pages');
        $records = $this->decode($this->request(self::JSON_URL))['records'];
        self::assertSame(
            ['url' => '/fileadmin/hero.png', 'mimeType' => 'image/png', 'width' => 2000, 'height' => 1000],
            $records['sys_file'][1]['_original'],
        );
    }

    #[Test]
    public function filesArePartOfTheStructure(): void
    {
        $children = array_column($this->decode($this->request(self::JSON_URL))['structure'][0]['children'], null, 'uid');
        self::assertContains('image', $children[11]['fields']);
        self::assertSame(
            [['table' => 'sys_file_reference', 'uid' => 11, 'fields' => ['alternative', 'title'], 'children' => []]],
            $children[11]['children'],
        );
        self::assertSame([13, 14], array_column($children[13]['children'], 'uid'));
        // The file belongs to the page in the teaser, not to the content element
        self::assertCount(1, $children[14]['children']);
        self::assertSame('pages', $children[14]['children'][0]['table']);
        self::assertSame(15, $children[14]['children'][0]['children'][0]['uid']);
    }

    #[Test]
    public function translatedRecordsUseTheirOwnReferences(): void
    {
        $data = $this->decode($this->request('https://example.com/de/?type=1766580'));
        self::assertSame('Held', $data['records']['tt_content'][15]['header']);
        self::assertSame([16], $data['records']['tt_content'][15]['image']);
        self::assertSame('Heldenbild', $data['records']['sys_file_reference'][16]['alternative']);
        self::assertSame([15], array_column($data['structure'][0]['children'], 'uid'));
    }

    #[Test]
    public function filesAreCollectedFromAllArguments(): void
    {
        $this->setUpTypoScript('@import "EXT:json_page/Tests/Functional/Fixtures/files.typoscript"');
        $data = $this->decode($this->request(self::JSON_URL));
        $records = $data['records'];

        // Paths of files, without a reference. TYPO3 indexes the file of the extension on the fly.
        self::assertSame(
            ['hero.png', 'Extension.svg', 'first.png', 'film.mp4'],
            array_column($records['sys_file'], 'name'),
        );
        self::assertSame(100, $records['sys_file'][1]['_variants'][0]['width']);
        self::assertContains('sys_file', array_column($data['structure'][0]['children'], 'table'));

        // UID of a reference, with an alternative text that does not come from the record
        self::assertArrayNotHasKey('alternative', $records['sys_file_reference'][21]);
        self::assertSame('Reference title', $records['sys_file_reference'][21]['title']);
        self::assertSame(200, $records['sys_file_reference'][21]['_variants'][0]['width']);

        // Videos are not processed
        self::assertSame([['url' => '/fileadmin/film.mp4', 'mimeType' => 'video/mp4']], $records['sys_file_reference'][22]['_variants']);
        self::assertSame([21, 22], $records['tt_content'][13]['assets']);
    }

    #[Test]
    public function extbaseFileReferencesAreCollected(): void
    {
        $collection = new RenderedFieldCollection();
        $request = (new ServerRequest('https://example.com/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withAttribute(RenderedFieldCollection::REQUEST_ATTRIBUTE, $collection);
        $GLOBALS['TYPO3_REQUEST'] = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));

        $model = new FileReference();
        $model->setOriginalResource($this->get(ResourceFactory::class)->getFileReferenceObject(13));
        $view = $this->get(ViewFactoryInterface::class)->create(new ViewFactoryData(request: $request));
        $view->getRenderingContext()->getTemplatePaths()->setTemplateSource('<f:image image="{image}" width="100" />');
        $view->assign('image', $model);

        self::assertStringContainsString('<img', $view->render());
        self::assertSame(13, $collection->getFiles()[0]->reference?->uid);
    }

    #[Test]
    public function jsonIsNotCachedIfFilesAreRenderedInUncachedObjects(): void
    {
        $this->setUpTypoScript('@import "EXT:json_page/Tests/Functional/Fixtures/uncachedFile.typoscript"');
        self::assertSame('Hero image', $this->decode($this->request(self::JSON_URL))['records']['sys_file_reference'][11]['alternative']);
        $this->getConnectionPool()->getConnectionForTable('sys_file_reference')
            ->update('sys_file_reference', ['alternative' => 'Changed'], ['uid' => 11]);
        self::assertSame('Changed', $this->decode($this->request(self::JSON_URL))['records']['sys_file_reference'][11]['alternative']);
    }

    #[Test]
    public function schemaDescribesFiles(): void
    {
        $data = $this->decode($this->request(self::JSON_URL));
        $schema = $this->decode($this->request($data['$schema']));
        self::assertEqualsCanonicalizing(array_keys($data['records']), array_keys($schema['properties']['records']['properties']));
        self::assertSame('array', $schema['$defs']['record.tt_content']['properties']['image']['type']);
        self::assertEqualsCanonicalizing(
            ['uid', '_type', 'uid_local', 'alternative', 'title', '_variants'],
            array_keys($schema['$defs']['record.sys_file_reference']['properties']),
        );
        self::assertSame(['$ref' => '#/$defs/fileVariant'], $schema['$defs']['record.sys_file_reference']['properties']['_variants']['items']);
    }

    #[Test]
    public function normalPageIsNotAffected(): void
    {
        $html = (string)$this->request('https://example.com/')->getBody();
        $this->request(self::JSON_URL);
        $this->get(CacheManager::class)->flushCachesInGroup('pages');
        self::assertSame(
            preg_match_all('/<(?:img|source)\b[^>]*>/', $html, $before),
            preg_match_all('/<(?:img|source)\b[^>]*>/', (string)$this->request('https://example.com/')->getBody(), $after),
        );
        self::assertNotEmpty($before[0]);
        self::assertSame($before, $after);
    }
}
