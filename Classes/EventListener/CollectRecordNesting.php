<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\EventListener;

use Mabolek\JsonPage\Collection\RenderedFieldCollection;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\ContentObject\Event\AfterContentObjectRendererInitializedEvent;

/**
 * Notes that TYPO3 is about to render a record, and which record it is rendered inside of.
 */
#[AsEventListener(identifier: 'json-page/collect-record-nesting')]
final readonly class CollectRecordNesting
{
    public function __construct(
        private TcaSchemaFactory $tcaSchemaFactory,
    ) {}

    public function __invoke(AfterContentObjectRendererInitializedEvent $event): void
    {
        // This event is dispatched very often, also in the backend, and the ContentObjectRenderer
        // does not always have a request. Thus, check the global request before asking for it.
        $globalRequest = $GLOBALS['TYPO3_REQUEST'] ?? null;
        if (!$globalRequest instanceof ServerRequestInterface
            || $globalRequest->getAttribute(RenderedFieldCollection::REQUEST_ATTRIBUTE) === null
        ) {
            return;
        }

        $contentObjectRenderer = $event->getContentObjectRenderer();
        if ($contentObjectRenderer->getCurrentTable() === '' || (int)($contentObjectRenderer->data['uid'] ?? 0) === 0) {
            return;
        }

        $request = $contentObjectRenderer->getRequest();
        $collection = $request->getAttribute(RenderedFieldCollection::REQUEST_ATTRIBUTE);
        if ($collection instanceof RenderedFieldCollection) {
            $parent = $request->getAttribute('currentContentObject');
            $collection->getStructure()->enterRecord(
                $contentObjectRenderer,
                $parent instanceof ContentObjectRenderer ? $parent : null,
                $this->resolveRecordType($contentObjectRenderer->getCurrentTable(), $contentObjectRenderer->data),
            );
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function resolveRecordType(string $table, array $row): ?string
    {
        if (!$this->tcaSchemaFactory->has($table) || !$this->tcaSchemaFactory->get($table)->supportsSubSchema()) {
            return null;
        }
        $typeInformation = $this->tcaSchemaFactory->get($table)->getSubSchemaTypeInformation();
        // The type is defined by a related record
        if ($typeInformation->isPointerToForeignFieldInForeignSchema()) {
            return null;
        }
        $type = (string)($row[$typeInformation->getFieldName()] ?? '');
        return $type !== '' ? $type : null;
    }
}
