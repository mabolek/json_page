<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Collection;

use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\ProcessedFile;

/**
 * A file as it is delivered to the visitor, for example a cropped or resized image.
 */
final readonly class FileVariant
{
    public function __construct(
        public string $url,
        public string $mimeType,
        public ?int $width = null,
        public ?int $height = null,
        public ?string $cropVariant = null,
    ) {}

    public static function fromFile(FileInterface $file, ?string $cropVariant = null): ?self
    {
        $url = (string)$file->getPublicUrl();
        if ($url === '') {
            return null;
        }
        return new self(
            $url,
            $file->getMimeType(),
            self::dimension($file, 'width'),
            self::dimension($file, 'height'),
            $cropVariant,
        );
    }

    private static function dimension(FileInterface $file, string $name): ?int
    {
        // A processed file can use the original file, if there was nothing to do
        if ($file instanceof ProcessedFile && $file->usesOriginalFile()) {
            $file = $file->getOriginalFile();
        }
        $value = $file->hasProperty($name) ? (int)$file->getProperty($name) : 0;
        return $value > 0 ? $value : null;
    }
}
