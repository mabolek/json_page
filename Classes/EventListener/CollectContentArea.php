<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\EventListener;

use Mabolek\JsonPage\Collection\RenderedFieldCollection;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Fluid\Event\ModifyRenderedContentAreaEvent;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Observes f:render.contentArea to know which records belong to which content area.
 */
#[AsEventListener(identifier: 'json-page/collect-content-area')]
final readonly class CollectContentArea
{
    public function __invoke(ModifyRenderedContentAreaEvent $event): void
    {
        $request = $event->getRequest();
        $collection = $request->getAttribute(RenderedFieldCollection::REQUEST_ATTRIBUTE);
        if ($collection instanceof RenderedFieldCollection) {
            $context = $request->getAttribute('currentContentObject');
            $collection->getStructure()->addContentArea(
                $event->getContentArea(),
                $context instanceof ContentObjectRenderer ? $context : null,
            );
        }
    }
}
