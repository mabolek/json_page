<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\EventListener;

use Mabolek\JsonPage\Collection\RenderedFieldCollection;
use Mabolek\JsonPage\Service\PageUriBuilder;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Event\AfterCacheableContentIsGeneratedEvent;

/**
 * Adds a link to the JSON to the HTML head of the page, so that it can be discovered.
 * The link is stored in the page cache together with the page.
 */
#[AsEventListener(identifier: 'json-page/add-alternate-link')]
final readonly class AddAlternateLink
{
    public function __construct(
        private PageUriBuilder $pageUriBuilder,
    ) {}

    public function __invoke(AfterCacheableContentIsGeneratedEvent $event): void
    {
        $request = $event->getRequest();
        $site = $request->getAttribute('site');
        if (!$site instanceof Site
            // Only defined if the site uses the site set
            || !$site->getSettings()->get('jsonPage.alternateLink', false)
            || $request->getAttribute('routing')->getPageType() !== '0'
            || $request->getAttribute(RenderedFieldCollection::REQUEST_ATTRIBUTE) !== null
        ) {
            return;
        }

        $content = $event->getContent();
        $position = stripos($content, '</head>');
        if ($position === false) {
            return;
        }

        $link = '<link ' . GeneralUtility::implodeAttributes([
            'rel' => 'alternate',
            'type' => 'application/json',
            'href' => (string)$this->pageUriBuilder->buildPublicUri($request, (string)$site->getSettings()->get('jsonPage.typeNum')),
        ], true) . ' />' . "\n";
        $event->setContent(substr_replace($content, $link, $position, 0));
    }
}
