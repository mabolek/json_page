<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Output;

use Mabolek\JsonPage\Collection\RenderedFieldCollection;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Builds a JSON Schema for the data document of the same page.
 *
 * Only describes tables and fields that are rendered on the page, so that it does not
 * reveal anything about the rest of the TYPO3 installation.
 */
final readonly class SchemaBuilder
{
    public function __construct(
        private LanguageServiceFactory $languageServiceFactory,
        private TcaSchemaFactory $tcaSchemaFactory,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(RenderedFieldCollection $collection, SiteLanguage $language): array
    {
        $languageService = $this->languageServiceFactory->createFromSiteLanguage($language);

        $fields = [];
        foreach ($collection->getFields() as $field) {
            $table = $field->record->table;
            $fields[$table][$field->name] ??= ['label' => $field->label, 'isRichText' => true];
            // Rich text can be enabled for some record types only
            $fields[$table][$field->name]['isRichText'] = $fields[$table][$field->name]['isRichText'] && $field->isRichText;
        }

        $recordType = ['description' => 'Record type, such as the type of a content element', 'type' => 'string'];
        $tables = [];
        $definitions = [];
        foreach ($fields as $table => $tableFields) {
            $properties = ['uid' => ['type' => 'integer'], '_type' => $recordType];
            foreach ($tableFields as $name => $field) {
                $properties[$name] = $this->withTitle($languageService->sL($field['label']), ['type' => 'string']);
                if ($field['isRichText']) {
                    $properties[$name]['contentMediaType'] = 'text/html';
                }
            }

            $title = $this->tcaSchemaFactory->get($table)->getTitle($languageService->sL(...));
            $definitions['record.' . $table] = $this->withTitle($title, [
                'type' => 'object',
                'properties' => $properties,
                'required' => ['uid'],
                'additionalProperties' => false,
            ]);
            $tables[$table] = [
                'description' => 'Records by UID',
                'type' => 'object',
                'propertyNames' => ['pattern' => '^[0-9]+$'],
                'additionalProperties' => ['$ref' => '#/$defs/record.' . $table],
            ];
        }

        $definitions['node'] = [
            'description' => 'A record at its position on the page',
            'type' => 'object',
            'properties' => [
                'table' => ['type' => 'string'],
                'uid' => ['type' => 'integer'],
                'type' => $recordType,
                'contentArea' => [
                    'description' => 'The content area (page layout column) that holds the record',
                    'type' => 'object',
                    'properties' => [
                        'identifier' => ['type' => 'string'],
                        'colPos' => ['type' => 'integer'],
                    ],
                    'required' => ['identifier', 'colPos'],
                    'additionalProperties' => false,
                ],
                'fields' => [
                    'description' => 'Names of the fields rendered at this position, in rendering order',
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                ],
                'children' => [
                    'description' => 'Records rendered inside this record, in rendering order',
                    'type' => 'array',
                    'items' => ['$ref' => '#/$defs/node'],
                ],
            ],
            'required' => ['table', 'uid', 'fields', 'children'],
            'additionalProperties' => false,
        ];

        $positiveInteger = ['type' => 'integer', 'minimum' => 1];
        $definitions['layout'] = [
            'type' => 'object',
            'properties' => [
                'identifier' => ['type' => 'string'],
                'title' => ['type' => 'string'],
                'contentAreas' => [
                    'type' => 'array',
                    'items' => ['$ref' => '#/$defs/layoutArea'],
                ],
            ],
            'required' => ['identifier', 'title', 'contentAreas'],
            'additionalProperties' => false,
        ];
        $definitions['layoutArea'] = [
            'description' => 'A content area and its position in the grid. Rows and columns are counted from 1.',
            'type' => 'object',
            'properties' => [
                'identifier' => ['type' => 'string'],
                'name' => ['type' => 'string'],
                'colPos' => ['type' => 'integer'],
                'row' => $positiveInteger,
                'column' => $positiveInteger,
                'rowSpan' => $positiveInteger,
                'columnSpan' => $positiveInteger,
                'records' => [
                    'description' => 'Rendered records directly inside the content area, in rendering order',
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'table' => ['type' => 'string'],
                            'uid' => ['type' => 'integer'],
                        ],
                        'required' => ['table', 'uid'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['identifier', 'name', 'colPos', 'row', 'column', 'rowSpan', 'columnSpan', 'records'],
            'additionalProperties' => false,
        ];

        return [
            '$schema' => 'https://json-schema.org/draft/2020-12/schema',
            'title' => 'JSON page',
            'type' => 'object',
            'properties' => [
                '$schema' => ['type' => 'string', 'format' => 'uri-reference'],
                'page' => [
                    'type' => 'object',
                    'properties' => [
                        'uid' => ['type' => 'integer'],
                        'url' => ['description' => 'URL of the HTML page', 'type' => 'string', 'format' => 'uri-reference'],
                        'language' => ['description' => 'Language tag, such as en-US', 'type' => 'string'],
                        'title' => ['type' => 'string'],
                    ],
                    'required' => ['uid', 'url', 'language', 'title'],
                    'additionalProperties' => false,
                ],
                'records' => [
                    'description' => 'Rendered records by table',
                    'type' => 'object',
                    'properties' => (object)$tables,
                    'additionalProperties' => false,
                ],
                'layout' => [
                    'description' => 'The backend layout of the page. Missing if the page has none.',
                    '$ref' => '#/$defs/layout',
                ],
                'structure' => [
                    'description' => 'Nesting of the rendered records on the page',
                    'type' => 'array',
                    'items' => ['$ref' => '#/$defs/node'],
                ],
            ],
            'required' => ['page', 'records', 'structure'],
            'additionalProperties' => false,
            '$defs' => $definitions,
        ];
    }

    /**
     * @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    private function withTitle(string $title, array $schema): array
    {
        return $title === '' ? $schema : ['title' => $title] + $schema;
    }
}
