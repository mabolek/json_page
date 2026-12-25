<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Collection;

use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\Page\PageParts;

/**
 * Collects the fields rendered during one page request.
 *
 * The collection travels as a request attribute, so there is no global state: Fields
 * are only collected for requests that carry a collection.
 */
final class RenderedFieldCollection
{
    public const REQUEST_ATTRIBUTE = 'json_page.collection';

    /**
     * @var list<RenderedField>
     */
    private array $fields = [];

    private readonly Structure $structure;

    private ?CacheDataCollector $cacheDataCollector = null;

    private ?PageParts $pageParts = null;

    private bool $hasUncachedFields = false;

    public function __construct()
    {
        $this->structure = new Structure();
    }

    public function add(RenderedField $field, ?ContentObjectRenderer $context): void
    {
        // The cache data collector is set when all cacheable content is done. Anything
        // rendered later comes from USER_INT or COA_INT objects.
        if ($this->cacheDataCollector !== null) {
            $this->hasUncachedFields = true;
        }

        $this->fields[] = $field;
        $this->structure->addField($field, $context);
    }

    /**
     * @return list<RenderedField>
     */
    public function getFields(): array
    {
        return $this->fields;
    }

    public function getStructure(): Structure
    {
        return $this->structure;
    }

    public function finishCacheableContent(CacheDataCollector $cacheDataCollector, PageParts $pageParts): void
    {
        $this->pageParts = $pageParts;
        $this->cacheDataCollector = $cacheDataCollector;
    }

    public function getCacheDataCollector(): ?CacheDataCollector
    {
        return $this->cacheDataCollector;
    }

    /**
     * The title given by the page title providers, for example of a plugin or EXT:seo. This is
     * the title in the HTML head, but without the website name.
     */
    public function getPageTitle(): string
    {
        $titles = $this->pageParts?->getPageTitle() ?? [];
        // The last provider is the one that was used
        return (string)end($titles);
    }

    public function hasUncachedFields(): bool
    {
        return $this->hasUncachedFields;
    }
}
