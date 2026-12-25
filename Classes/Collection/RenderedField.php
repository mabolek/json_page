<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Collection;

final readonly class RenderedField
{
    public function __construct(
        public RecordReference $record,
        public string $name,
        public string $value,
        public string $label = '',
        public bool $isRichText = false,
    ) {}
}
