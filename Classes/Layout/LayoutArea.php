<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Layout;

/**
 * A content area and its position in the grid of the backend layout.
 */
final readonly class LayoutArea
{
    public function __construct(
        public string $identifier,
        public string $name,
        public int $colPos,
        public int $row,
        public int $column,
        public int $rowSpan,
        public int $columnSpan,
    ) {}
}
