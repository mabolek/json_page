<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\EventListener;

use Mabolek\JsonPage\Collection\RecordReference;
use Mabolek\JsonPage\Collection\RenderedField;
use Mabolek\JsonPage\Collection\RenderedFieldCollection;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Schema\Field\TextFieldType;
use TYPO3\CMS\Fluid\Event\BeforeRenderTextEvent;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Observes f:render.text. Never changes the rendered output.
 *
 * A listener that calls setRenderedText() stops the event. Such listeners must be
 * registered with after: 'json-page/collect-rendered-field'.
 */
#[AsEventListener(identifier: 'json-page/collect-rendered-field')]
final readonly class CollectRenderedField
{
    public function __invoke(BeforeRenderTextEvent $event): void
    {
        $request = $event->getRequest();
        $collection = $request?->getAttribute(RenderedFieldCollection::REQUEST_ATTRIBUTE);
        if (!$collection instanceof RenderedFieldCollection) {
            return;
        }

        $fieldSchema = $event->getFieldSchema();
        $context = $request->getAttribute('currentContentObject');
        $collection->add(
            new RenderedField(
                record: RecordReference::fromRecord($event->getTable(), $event->getRecord(), $this->resolveRecordType($event)),
                name: $event->getFieldName(),
                value: $event->getValue(),
                label: $fieldSchema->getLabel(),
                isRichText: $fieldSchema instanceof TextFieldType && $fieldSchema->isRichText(),
            ),
            $context instanceof ContentObjectRenderer ? $context : null,
        );
    }

    /**
     * The full type is the table name, followed by a dot and the record type, if there is one.
     */
    private function resolveRecordType(BeforeRenderTextEvent $event): ?string
    {
        $type = substr($event->getFullType(), strlen($event->getTable()) + 1);
        return $type !== '' ? $type : null;
    }
}
