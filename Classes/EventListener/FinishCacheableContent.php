<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\EventListener;

use Mabolek\JsonPage\Collection\RenderedFieldCollection;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Frontend\Event\AfterCacheableContentIsGeneratedEvent;

/**
 * Hands the cache tags and title of the page to the collection, and marks the point where
 * cacheable content ends and USER_INT and COA_INT rendering begins.
 */
#[AsEventListener(identifier: 'json-page/finish-cacheable-content')]
final readonly class FinishCacheableContent
{
    public function __invoke(AfterCacheableContentIsGeneratedEvent $event): void
    {
        $request = $event->getRequest();
        $collection = $request->getAttribute(RenderedFieldCollection::REQUEST_ATTRIBUTE);
        if ($collection instanceof RenderedFieldCollection) {
            $collection->finishCacheableContent(
                $request->getAttribute('frontend.cache.collector'),
                $request->getAttribute('frontend.page.parts'),
            );
        }
    }
}
