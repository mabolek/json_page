<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Service;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\HttpUtility;
use TYPO3\CMS\Frontend\Page\CacheHashCalculator;

/**
 * Builds URIs of the requested page with another page type.
 */
final readonly class PageUriBuilder
{
    public function __construct(
        private CacheHashCalculator $cacheHashCalculator,
    ) {}

    /**
     * For internal requests. Includes all arguments of the request.
     */
    public function buildInternalUri(ServerRequestInterface $request): UriInterface
    {
        $arguments = $this->getPageArguments($request)->getArguments();
        // The router calculates a new cHash.
        unset($arguments['cHash'], $arguments['id'], $arguments['type']);
        $uri = $this->generate($request, $arguments);

        // The site base can be just a path, such as "/".
        if ($uri->getHost() === '') {
            $uri = $uri
                ->withScheme($request->getUri()->getScheme())
                ->withHost($request->getUri()->getHost())
                ->withPort($request->getUri()->getPort());
        }
        return $uri;
    }

    /**
     * For URIs that are part of the output, which is cached and visible to everyone.
     *
     * Only includes arguments that TYPO3 has verified. The router adds a valid cHash to the URI,
     * so other arguments would allow visitors to have arbitrary parameters signed. Arguments
     * that do not influence the page, such as tracking parameters, are left out as well.
     */
    public function buildPublicUri(ServerRequestInterface $request, string $pageType = '0'): UriInterface
    {
        $pageArguments = $this->getPageArguments($request);
        $arguments = array_replace_recursive(
            $pageArguments->getStaticArguments(),
            $this->getVerifiedArguments($pageArguments),
        );
        $mountPoint = $request->getAttribute('frontend.page.information')->getMountPoint();
        if ($mountPoint !== '') {
            $arguments['MP'] = $mountPoint;
        }
        if ($pageType !== '0') {
            $arguments['type'] = $pageType;
        }
        return $this->generate($request, $arguments);
    }

    /**
     * @return array<string, mixed>
     */
    private function getVerifiedArguments(PageArguments $pageArguments): array
    {
        $cacheHash = $pageArguments->getArguments()['cHash'] ?? '';
        $relevantParameters = $this->cacheHashCalculator->getRelevantParameters(
            HttpUtility::buildQueryString(['id' => $pageArguments->getPageId()] + $pageArguments->getDynamicArguments()),
        );
        if ($relevantParameters === []
            || !is_string($cacheHash)
            || !hash_equals($this->cacheHashCalculator->calculateCacheHash($relevantParameters), $cacheHash)
        ) {
            return [];
        }
        unset($relevantParameters['id']);
        // Names of nested parameters are flat, such as "tx_news[id]"
        parse_str(HttpUtility::buildQueryString($relevantParameters), $arguments);
        return $arguments;
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function generate(ServerRequestInterface $request, array $arguments): UriInterface
    {
        /** @var Site $site */
        $site = $request->getAttribute('site');
        $arguments['_language'] = $request->getAttribute('language') ?? $site->getDefaultLanguage();
        return $site->getRouter()->generateUri($this->getPageArguments($request)->getPageId(), $arguments);
    }

    private function getPageArguments(ServerRequestInterface $request): PageArguments
    {
        return $request->getAttribute('routing');
    }
}
