<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Output;

/**
 * Describes the page that the data belongs to.
 */
final readonly class PageMetadata
{
    /**
     * @param string $language Language tag, such as "en-US"
     */
    public function __construct(
        public int $uid,
        public string $url,
        public string $language,
        public string $title,
    ) {}
}
