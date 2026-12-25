<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Output;

use Mabolek\JsonPage\Collection\RenderedFieldCollection;
use Mabolek\JsonPage\Collection\StructureNode;
use Mabolek\JsonPage\Layout\Layout;

/**
 * Builds the data document: Page metadata, records by table and UID, the page layout, and how the
 * records are nested on the page.
 */
final readonly class DataBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function build(RenderedFieldCollection $collection, PageMetadata $page, ?Layout $layout, string $schemaUri): array
    {
        $tables = [];
        foreach ($collection->getFields() as $field) {
            $record = $field->record;
            // The underscore avoids conflicts with fields that are named "type"
            $tables[$record->table][$record->uid] ??= ['uid' => $record->uid]
                + ($record->type !== null ? ['_type' => $record->type] : []);
            $tables[$record->table][$record->uid][$field->name] ??= $field->value;
        }

        $structure = $this->buildNodes($collection->getStructure()->getRootNodes(), null, $layout);

        $data = [
            '$schema' => $schemaUri,
            'page' => [
                'uid' => $page->uid,
                'url' => $page->url,
                'language' => $page->language,
                'title' => $page->title,
            ],
            // Objects, so that UIDs and empty results never become JSON arrays
            'records' => (object)array_map(static fn(array $records): object => (object)$records, $tables),
        ];
        if ($layout !== null) {
            $data['layout'] = $this->buildLayout($layout, $structure);
        }
        $data['structure'] = $structure;
        return $data;
    }

    /**
     * @param list<StructureNode> $nodes
     * @return list<array<string, mixed>>
     */
    private function buildNodes(array $nodes, ?StructureNode $parentNode, ?Layout $layout): array
    {
        $result = [];
        foreach ($nodes as $node) {
            if (!$node->hasContent()) {
                continue;
            }
            $data = [
                'table' => $node->record->table,
                'uid' => $node->record->uid,
            ];
            if ($node->record->type !== null) {
                $data['type'] = $node->record->type;
            }
            $contentArea = $node->getContentArea() ?? $this->inferContentArea($node, $parentNode, $layout);
            if ($contentArea !== null) {
                $data['contentArea'] = $contentArea;
            }
            $data['fields'] = $node->getFields();
            $data['children'] = $this->buildNodes($node->getChildren(), $node, $layout);
            $result[] = $data;
        }
        return $result;
    }

    /**
     * The template did not tell which content area the record belongs to, so compare its colPos
     * with the backend layout.
     *
     * This is only reliable for content that is rendered directly on the page, and stored on
     * the page. Content from other pages, such as a footer, and content in containers can use
     * the same colPos without belonging to the content area.
     *
     * @return array{identifier: string, colPos: int}|null
     */
    private function inferContentArea(StructureNode $node, ?StructureNode $parentNode, ?Layout $layout): ?array
    {
        $record = $node->record;
        if ($layout === null
            || $parentNode?->record->table !== 'pages'
            || $record->table !== 'tt_content'
            || $record->pid !== $layout->contentPageUid
            || $record->colPos === null
        ) {
            return null;
        }
        $area = $layout->getAreaByColPos($record->colPos);
        return $area !== null ? ['identifier' => $area->identifier, 'colPos' => $area->colPos] : null;
    }

    /**
     * @param list<array<string, mixed>> $structure
     * @return array<string, mixed>
     */
    private function buildLayout(Layout $layout, array $structure): array
    {
        $records = [];
        foreach ($structure as $rootNode) {
            foreach ($rootNode['children'] as $node) {
                if (isset($node['contentArea'])) {
                    $records[$node['contentArea']['colPos']][] = ['table' => $node['table'], 'uid' => $node['uid']];
                }
            }
        }

        $contentAreas = [];
        foreach ($layout->areas as $area) {
            $contentAreas[] = [
                'identifier' => $area->identifier,
                'name' => $area->name,
                'colPos' => $area->colPos,
                'row' => $area->row,
                'column' => $area->column,
                'rowSpan' => $area->rowSpan,
                'columnSpan' => $area->columnSpan,
                'records' => $records[$area->colPos] ?? [],
            ];
        }
        return [
            'identifier' => $layout->identifier,
            'title' => $layout->title,
            'contentAreas' => $contentAreas,
        ];
    }
}
