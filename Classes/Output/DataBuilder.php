<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Output;

use Mabolek\JsonPage\Collection\FileVariant;
use Mabolek\JsonPage\Collection\RecordReference;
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
     * @param bool $includeOriginalFiles Whether to include the URLs of the original files, not only of the rendered variants
     * @return array<string, mixed>
     */
    public function build(
        RenderedFieldCollection $collection,
        PageMetadata $page,
        ?Layout $layout,
        string $schemaUri,
        bool $includeOriginalFiles = false,
    ): array {
        $tables = [];
        foreach ($collection->getFields() as $field) {
            $this->addRecord($tables, $field->record);
            $tables[$field->record->table][$field->record->uid][$field->name] ??= $field->value;
        }
        $this->addFiles($tables, $collection, $includeOriginalFiles);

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
     * @param array<string, array<int, array<string, mixed>>> $tables
     */
    private function addRecord(array &$tables, RecordReference $record): void
    {
        // The underscore avoids conflicts with fields that are named "type"
        $tables[$record->table][$record->uid] ??= ['uid' => $record->uid]
            + ($record->type !== null ? ['_type' => $record->type] : []);
    }

    /**
     * Files are records in sys_file. Usually, other records use them through a file reference.
     *
     * @param array<string, array<int, array<string, mixed>>> $tables
     */
    private function addFiles(array &$tables, RenderedFieldCollection $collection, bool $includeOriginalFiles): void
    {
        foreach ($collection->getFiles() as $file) {
            $reference = $file->reference;
            if ($file->owner !== null && $reference !== null) {
                $this->addRecord($tables, $file->owner);
                $references = $tables[$file->owner->table][$file->owner->uid][$file->ownerField] ?? [];
                if (is_array($references) && !in_array($reference->uid, $references, true)) {
                    $references[] = $reference->uid;
                    $tables[$file->owner->table][$file->owner->uid][$file->ownerField] = $references;
                }
            }
            if ($reference !== null) {
                $this->addRecord($tables, $reference);
                $tables[$reference->table][$reference->uid] += ['uid_local' => $file->file->uid] + $file->referenceFields;
            }

            $this->addRecord($tables, $file->file);
            $tables[$file->file->table][$file->file->uid] += ['name' => $file->name, 'mime_type' => $file->mimeType];
            if ($includeOriginalFiles && $file->original !== null) {
                $tables[$file->file->table][$file->file->uid]['_original'] = $this->buildVariant($file->original);
            }

            $record = $reference ?? $file->file;
            $variants = $tables[$record->table][$record->uid]['_variants'] ?? [];
            foreach ($file->variants as $variant) {
                if (!in_array($variant->url, array_column($variants, 'url'), true)) {
                    $variants[] = $this->buildVariant($variant);
                }
            }
            $tables[$record->table][$record->uid]['_variants'] = $variants;
        }
    }

    /**
     * @return array<string, string|int>
     */
    private function buildVariant(FileVariant $variant): array
    {
        return array_filter([
            'url' => $variant->url,
            'mimeType' => $variant->mimeType,
            'width' => $variant->width,
            'height' => $variant->height,
            'cropVariant' => $variant->cropVariant,
        ], static fn(string|int|null $value): bool => $value !== null);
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
