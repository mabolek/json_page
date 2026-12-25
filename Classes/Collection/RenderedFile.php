<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Collection;

use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;

/**
 * A file rendered by a ViewHelper, either through a file reference or directly.
 */
final readonly class RenderedFile
{
    /**
     * @param RecordReference $file Record in sys_file
     * @param RecordReference|null $reference Record in sys_file_reference, if the file is used through one
     * @param RecordReference|null $owner Record that the file reference belongs to
     * @param string $ownerField Field of the owner that holds the file reference
     * @param list<FileVariant> $variants
     * @param array<string, string> $referenceFields Rendered fields of the file reference, such as the alternative text
     */
    public function __construct(
        public RecordReference $file,
        public string $name,
        public string $mimeType,
        public ?FileVariant $original,
        public array $variants,
        public ?RecordReference $reference = null,
        public ?RecordReference $owner = null,
        public string $ownerField = '',
        public array $referenceFields = [],
    ) {}

    /**
     * @param list<FileVariant> $variants
     * @param array<string, string> $referenceFields
     */
    public static function create(File|FileReference $fileOrReference, array $variants, array $referenceFields = []): self
    {
        $file = $fileOrReference instanceof FileReference ? $fileOrReference->getOriginalFile() : $fileOrReference;
        $reference = null;
        $owner = null;
        $ownerField = '';
        if ($fileOrReference instanceof FileReference) {
            $row = $fileOrReference->getReferenceProperties();
            if ((int)($row['uid'] ?? 0) > 0) {
                $reference = RecordReference::fromRow('sys_file_reference', $row);
            }
            $ownerTable = (string)($row['tablenames'] ?? '');
            $ownerUid = (int)($row['uid_foreign'] ?? 0);
            if ($reference !== null && $ownerTable !== '' && $ownerUid > 0) {
                $owner = new RecordReference($ownerTable, $ownerUid, $ownerUid);
                $ownerField = (string)($row['fieldname'] ?? '');
            }
        }
        return new self(
            file: new RecordReference('sys_file', $file->getUid(), $file->getUid(), (string)$file->getType()),
            name: $file->getName(),
            mimeType: $file->getMimeType(),
            original: FileVariant::fromFile($file),
            variants: $variants,
            reference: $reference,
            owner: $owner,
            ownerField: $ownerField,
            referenceFields: $reference !== null ? $referenceFields : [],
        );
    }

    /**
     * The same file, but with the owner as it is known in the structure of the page.
     */
    public function withOwner(RecordReference $owner): self
    {
        return new self(
            $this->file,
            $this->name,
            $this->mimeType,
            $this->original,
            $this->variants,
            $this->reference,
            $owner,
            $this->ownerField,
            $this->referenceFields,
        );
    }
}
