<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Collection;

use TYPO3\CMS\Core\Domain\RecordInterface;
use TYPO3\CMS\Core\Page\ContentArea;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Records which record is rendered inside which other record.
 *
 * TYPO3 initializes a ContentObjectRenderer before rendering a record. The request handed to
 * it holds the ContentObjectRenderer of the surrounding record, which gives the nesting.
 */
final class Structure
{
    /**
     * @var array<string, StructureNode>
     */
    private array $rootNodes = [];

    /**
     * @var \WeakMap<ContentObjectRenderer, StructureNode> The record currently rendered by a ContentObjectRenderer
     */
    private \WeakMap $currentNodes;

    /**
     * @var \WeakMap<ContentObjectRenderer, StructureNode> The first record rendered by a ContentObjectRenderer
     */
    private \WeakMap $firstNodes;

    /**
     * @var array<string, StructureNode> The latest position of each record
     */
    private array $latestNodes = [];

    public function __construct()
    {
        $this->currentNodes = new \WeakMap();
        $this->firstNodes = new \WeakMap();
    }

    /**
     * To be called before the record of the ContentObjectRenderer is rendered.
     */
    public function enterRecord(ContentObjectRenderer $contentObjectRenderer, ?ContentObjectRenderer $parent, ?string $recordType): void
    {
        $record = RecordReference::fromRow($contentObjectRenderer->getCurrentTable(), $contentObjectRenderer->data, $recordType);

        $parentNode = match (true) {
            $parent === null => null,
            // A plugin that iterates over rows using its own ContentObjectRenderer
            $parent === $contentObjectRenderer => $this->firstNodes[$parent] ?? null,
            default => $this->findNode($parent),
        };

        $node = $this->nodeInside($parentNode, $record);
        $this->currentNodes[$contentObjectRenderer] = $node;
        $this->firstNodes[$contentObjectRenderer] ??= $node;
    }

    public function addField(RenderedField $field, ?ContentObjectRenderer $context): void
    {
        $contextNode = $this->findNode($context);
        $this->nodeInside($contextNode, $field->record)->addField($field->name);
    }

    /**
     * Adds a file inside the record that it belongs to.
     *
     * @return RecordReference|null The owner, as it is known in the structure
     */
    public function addFile(RenderedFile $file, ?ContentObjectRenderer $context): ?RecordReference
    {
        $node = $this->findNode($context);
        $owner = null;
        if ($file->owner !== null) {
            $node = $this->findOwner($node, $file->owner) ?? $this->nodeInside($node, $file->owner);
            $node->addField($file->ownerField);
            $owner = $node->record;
        }

        $fileNode = $this->nodeInside($node, $file->reference ?? $file->file);
        $fileNode->markAsFile();
        foreach (array_keys($file->referenceFields) as $field) {
            $fileNode->addField($field);
        }
        return $owner;
    }

    public function addContentArea(ContentArea $contentArea, ?ContentObjectRenderer $context): void
    {
        $contextNode = $this->findNode($context);
        foreach ($contentArea->getRecords() as $record) {
            if (!$record instanceof RecordInterface) {
                continue;
            }
            $reference = RecordReference::fromRecord($record->getMainType(), $record);
            $node = $contextNode !== null
                ? $contextNode->findChild($reference)
                : ($this->rootNodes[$reference->getKey()] ?? null);
            $node?->setContentArea($contentArea->getIdentifier(), $contentArea->getColPos());
        }
    }

    /**
     * @return list<StructureNode>
     */
    public function getRootNodes(): array
    {
        return array_values($this->rootNodes);
    }

    /**
     * USER_INT and COA_INT objects are rendered with a restored copy of the original
     * ContentObjectRenderer. In that case, use the latest position of its record.
     */
    private function findNode(?ContentObjectRenderer $contentObjectRenderer): ?StructureNode
    {
        if ($contentObjectRenderer === null) {
            return null;
        }
        return $this->currentNodes[$contentObjectRenderer]
            ?? $this->latestNodes[RecordReference::fromRow($contentObjectRenderer->getCurrentTable(), $contentObjectRenderer->data)->getKey()]
            ?? null;
    }

    /**
     * File references only know one UID of their owner, while the structure also knows its
     * type and the UID of the default language.
     */
    private function findOwner(?StructureNode $contextNode, RecordReference $owner): ?StructureNode
    {
        $candidates = $contextNode !== null ? [$contextNode, ...$contextNode->getChildren()] : $this->getRootNodes();
        foreach ($candidates as $node) {
            if ($node->record->matches($owner->table, $owner->uid)) {
                return $node;
            }
        }
        return null;
    }

    private function nodeInside(?StructureNode $parentNode, RecordReference $record): StructureNode
    {
        $node = match (true) {
            $parentNode === null => $this->rootNodes[$record->getKey()] ??= new StructureNode($record),
            // Rendering another part of the same record, for example with f:cObject
            $parentNode->record->getKey() === $record->getKey() => $parentNode,
            default => $parentNode->child($record),
        };
        return $this->latestNodes[$record->getKey()] = $node;
    }
}
