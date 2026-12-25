<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\UserFunction;

use Mabolek\JsonPage\Collection\RecordReference;
use Mabolek\JsonPage\Collection\RenderedFieldCollection;
use Mabolek\JsonPage\Layout\LayoutFactory;
use Mabolek\JsonPage\Output\DataBuilder;
use Mabolek\JsonPage\Output\PageMetadata;
use Mabolek\JsonPage\Output\SchemaBuilder;
use Mabolek\JsonPage\Service\PageRequestService;
use Mabolek\JsonPage\Service\PageUriBuilder;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;

/**
 * Content of the two JSON page types. The results are stored in the TYPO3 page cache, like
 * the output of any other page type.
 */
#[Autoconfigure(public: true)]
final readonly class JsonPageController
{
    public function __construct(
        private PageRequestService $pageRequestService,
        private PageUriBuilder $pageUriBuilder,
        private LayoutFactory $layoutFactory,
        private DataBuilder $dataBuilder,
        private SchemaBuilder $schemaBuilder,
    ) {}

    /**
     * @param array<string, mixed> $configuration
     */
    #[AsAllowedCallable]
    public function data(string $content, array $configuration, ServerRequestInterface $request): string
    {
        $schemaUri = $this->pageUriBuilder->buildPublicUri($request, (string)($configuration['schemaTypeNum'] ?? '0'));
        $layout = $this->layoutFactory->create(
            $request->getAttribute('frontend.page.information'),
            $this->getLanguage($request),
        );
        if ($layout?->recordUid !== null) {
            $request->getAttribute('frontend.cache.collector')->addCacheTags(new CacheTag('backend_layout_' . $layout->recordUid));
        }
        $collection = $this->collect($request);
        return $this->encode($this->dataBuilder->build(
            $collection,
            $this->createPageMetadata($request, $collection),
            $layout,
            (string)$schemaUri,
            (bool)($configuration['includeOriginalFiles'] ?? false),
        ));
    }

    /**
     * @param array<string, mixed> $configuration
     */
    #[AsAllowedCallable]
    public function schema(string $content, array $configuration, ServerRequestInterface $request): string
    {
        return $this->encode($this->schemaBuilder->build($this->collect($request), $this->getLanguage($request)));
    }

    private function createPageMetadata(ServerRequestInterface $request, RenderedFieldCollection $collection): PageMetadata
    {
        $pageRecord = $request->getAttribute('frontend.page.information')->getPageRecord();
        return new PageMetadata(
            uid: RecordReference::fromRow('pages', $pageRecord)->uid,
            url: (string)$this->pageUriBuilder->buildPublicUri($request),
            language: $this->getLanguage($request)->getHreflang(),
            // There is no rendered title if the page has no HTML head
            title: $collection->getPageTitle() ?: (string)$pageRecord['title'],
        );
    }

    private function getLanguage(ServerRequestInterface $request): SiteLanguage
    {
        return $request->getAttribute('language') ?? $request->getAttribute('site')->getDefaultLanguage();
    }

    private function collect(ServerRequestInterface $request): RenderedFieldCollection
    {
        if ($request->getAttribute(RenderedFieldCollection::REQUEST_ATTRIBUTE) !== null) {
            throw new \LogicException('The JSON page types can not be rendered from within themselves.', 1766580001);
        }

        $collection = new RenderedFieldCollection();
        $pageCacheInstruction = new CacheInstruction();
        $pageCacheInstruction->disableCache('EXT:json_page: All fields must be rendered to be collected.');

        $response = $this->pageRequestService->requestPage($request, $collection, $pageCacheInstruction);
        if ($response->getStatusCode() !== 200) {
            // Leaves the rendering process, so the error is not written to the page cache.
            throw new PropagateResponseException(
                new JsonResponse(
                    ['error' => 'The page could not be rendered. It responded with status code ' . $response->getStatusCode() . '.'],
                    500,
                    ['Cache-Control' => 'private, no-store'],
                ),
                1766580002,
            );
        }

        $this->transferCacheInformation($request, $collection, $pageCacheInstruction);
        return $collection;
    }

    /**
     * The JSON must be flushed together with the page, and must not be cached if the
     * page itself is not cacheable.
     */
    private function transferCacheInformation(
        ServerRequestInterface $request,
        RenderedFieldCollection $collection,
        CacheInstruction $pageCacheInstruction,
    ): void {
        $pageCacheDataCollector = $collection->getCacheDataCollector();
        if ($pageCacheDataCollector !== null) {
            $cacheDataCollector = $request->getAttribute('frontend.cache.collector');
            $cacheDataCollector->addCacheTags(...$pageCacheDataCollector->getCacheTags());
            $cacheDataCollector->restrictMaximumLifetime($pageCacheDataCollector->resolveLifetime());
        }

        $cacheInstruction = $request->getAttribute('frontend.cache.instruction');
        if ($collection->hasUncachedFields()) {
            $cacheInstruction->disableCache('EXT:json_page: The page renders fields or files in USER_INT or COA_INT objects.');
        }
        // The first reason is our own. Any other means that the page is not cacheable.
        if (count($pageCacheInstruction->getDisabledCacheReasons()) > 1) {
            $cacheInstruction->disableCache('EXT:json_page: The page is not cacheable.');
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function encode(array $data): string
    {
        return json_encode(
            $data,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
        );
    }
}
