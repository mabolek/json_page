<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Collection;

/**
 * A record at its position on the page.
 */
final class StructureNode
{
    /**
     * @var array<string, true> Field names as keys, in rendering order
     */
    private array $fields = [];

    /**
     * @var array<string, StructureNode> In rendering order
     */
    private array $children = [];

    /**
     * @var array{identifier: string, colPos: int}|null
     */
    private ?array $contentArea = null;

    private bool $isFile = false;

    public function __construct(
        public readonly RecordReference $record,
    ) {}

    public function addField(string $name): void
    {
        $this->fields[$name] = true;
    }

    /**
     * @return list<string>
     */
    public function getFields(): array
    {
        return array_map(strval(...), array_keys($this->fields));
    }

    /**
     * Files are part of the output, even if none of their fields are rendered.
     */
    public function markAsFile(): void
    {
        $this->isFile = true;
    }

    /**
     * Returns the node of the record inside this node. Adds it, if necessary.
     */
    public function child(RecordReference $record): self
    {
        return $this->children[$record->getKey()] ??= new self($record);
    }

    public function findChild(RecordReference $record): ?self
    {
        return $this->children[$record->getKey()] ?? null;
    }

    /**
     * @return list<StructureNode>
     */
    public function getChildren(): array
    {
        return array_values($this->children);
    }

    /**
     * To be called if a template explicitly renders the record as part of a content area.
     */
    public function setContentArea(string $identifier, int $colPos): void
    {
        $this->contentArea ??= ['identifier' => $identifier, 'colPos' => $colPos];
    }

    /**
     * @return array{identifier: string, colPos: int}|null
     */
    public function getContentArea(): ?array
    {
        return $this->contentArea;
    }

    /**
     * Records without rendered fields, neither their own nor nested, are not part of the output.
     */
    public function hasContent(): bool
    {
        if ($this->isFile || $this->fields !== []) {
            return true;
        }
        foreach ($this->children as $child) {
            if ($child->hasContent()) {
                return true;
            }
        }
        return false;
    }
}
