<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Layout;

/**
 * The backend layout selected for a page.
 */
final readonly class Layout
{
    /**
     * @param int $contentPageUid UID of the page that stores the content of the content areas
     * @param int|null $recordUid UID, if the backend layout is a database record
     * @param list<LayoutArea> $areas
     */
    public function __construct(
        public string $identifier,
        public string $title,
        public int $contentPageUid,
        public ?int $recordUid,
        public array $areas,
    ) {}

    public function getAreaByColPos(int $colPos): ?LayoutArea
    {
        foreach ($this->areas as $area) {
            if ($area->colPos === $colPos) {
                return $area;
            }
        }
        return null;
    }
}
