<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Collection;

use TYPO3\CMS\Core\Domain\Record;
use TYPO3\CMS\Core\Domain\RecordInterface;
use TYPO3\CMS\Extbase\DomainObject\AbstractDomainObject;
use TYPO3\CMS\Extbase\DomainObject\DomainObjectInterface;

/**
 * Identifies a record.
 */
final readonly class RecordReference
{
    /**
     * @param int $baseUid UID used by TYPO3 to address the record: The default language UID of translated records
     * @param int $uid UID of the database row that holds the values: The UID of the translation, if there is one
     * @param string|null $type Record type, such as the CType of content elements, for tables that have types
     * @param int|null $pid UID of the page that stores the record, if known
     * @param int|null $colPos Column of the page layout, for tables that have this field
     */
    public function __construct(
        public string $table,
        public int $baseUid,
        public int $uid,
        public ?string $type = null,
        public ?int $pid = null,
        public ?int $colPos = null,
    ) {}

    public static function fromRecord(string $table, RecordInterface|DomainObjectInterface $record, ?string $type = null): self
    {
        $baseUid = (int)$record->getUid();
        $uid = match (true) {
            $record instanceof Record => $record->getOverlaidUid(),
            $record instanceof DomainObjectInterface => (int)($record->_getProperty(AbstractDomainObject::PROPERTY_LOCALIZED_UID) ?? $baseUid),
            default => $baseUid,
        };
        $row = $record instanceof RecordInterface ? $record->getRawRecord()?->toArray() : null;
        $type ??= $record instanceof RecordInterface ? $record->getRecordType() : null;
        return new self($table, $baseUid, $uid, $type, self::integerOrNull($row, 'pid'), self::integerOrNull($row, 'colPos'));
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(string $table, array $row, ?string $type = null): self
    {
        $baseUid = (int)($row['uid'] ?? 0);
        // Rows of the Record API hold the same information in "_computed"
        $computed = is_array($row['_computed'] ?? null) ? $row['_computed'] : [];
        $uid = (int)($computed['localizedUid'] ?? $row['_LOCALIZED_UID'] ?? $computed['versionedUid'] ?? $row['_ORIG_uid'] ?? $baseUid);
        return new self($table, $baseUid, $uid, $type, self::integerOrNull($row, 'pid'), self::integerOrNull($row, 'colPos'));
    }

    public function getKey(): string
    {
        return $this->table . ':' . $this->uid;
    }

    public function matches(string $table, int $uid): bool
    {
        return $this->table === $table && ($this->uid === $uid || $this->baseUid === $uid);
    }

    /**
     * @param array<string, mixed>|null $row
     */
    private static function integerOrNull(?array $row, string $field): ?int
    {
        return isset($row[$field]) ? (int)$row[$field] : null;
    }
}
