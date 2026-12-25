<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Service;

use Mabolek\JsonPage\Collection\RenderedFieldCollection;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;
use TYPO3\CMS\Frontend\Http\Application;

/**
 * Renders the default page type (0) of the current page with an in-process sub-request.
 *
 * Follows the approach of TYPO3\CMS\Core\Error\PageErrorHandler\PageContentErrorHandler.
 */
final readonly class PageRequestService
{
    /**
     * Request attributes that belong to the outer request.
     */
    private const OUTER_ATTRIBUTES = [
        'currentContentObject',
        'extbase',
        'frontend.cache.collector',
        'frontend.page.information',
        'frontend.page.parts',
        'frontend.register.stack',
        'frontend.response.data',
        'frontend.typoscript',
        'routing',
    ];

    public function __construct(
        private Application $application,
        private PageRenderer $pageRenderer,
        private PageUriBuilder $pageUriBuilder,
    ) {}

    /**
     * The cache instruction must have caching disabled. Otherwise, a cached page is
     * returned without rendering its fields.
     */
    public function requestPage(
        ServerRequestInterface $request,
        RenderedFieldCollection $collection,
        CacheInstruction $cacheInstruction,
    ): ResponseInterface {
        $uri = $this->pageUriBuilder->buildInternalUri($request);
        parse_str($uri->getQuery(), $queryParameters);
        // Keep simulated time and user group when previewing.
        $queryParameters += array_intersect_key(
            $request->getQueryParams(),
            ['ADMCMD_simTime' => true, 'ADMCMD_simUser' => true],
        );

        $subRequest = $request
            ->withMethod('GET')
            ->withParsedBody(null)
            ->withUri($uri)
            ->withQueryParams($queryParameters);
        foreach (self::OUTER_ATTRIBUTES as $attribute) {
            $subRequest = $subRequest->withoutAttribute($attribute);
        }
        $subRequest = $subRequest
            ->withAttribute('originalRequest', $request)
            ->withAttribute('frontend.cache.instruction', $cacheInstruction)
            ->withAttribute(RenderedFieldCollection::REQUEST_ATTRIBUTE, $collection);

        $globalRequest = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $this->pageRenderer->reset($request);
        try {
            return $this->application->handle($subRequest);
        } finally {
            $this->pageRenderer->reset($request);
            $GLOBALS['TYPO3_REQUEST'] = $globalRequest;
        }
    }
}
