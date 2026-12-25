<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Fluid;

use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Resource\Event\AfterFileProcessingEvent;
use TYPO3\CMS\Core\Resource\ProcessedFile;

/**
 * Finds out which processed files are used by a piece of code.
 *
 * The event is also dispatched if TYPO3 has processed the file before. It only knows the
 * original file, not the file reference. Therefore, this is not enough to collect files.
 */
final class ProcessedFileRecorder
{
    /**
     * @var list<ProcessedFile>|null Null if not recording
     */
    private ?array $processedFiles = null;

    /**
     * @template T
     * @param \Closure(): T $callback
     * @return array{T, list<ProcessedFile>}
     */
    public function record(\Closure $callback): array
    {
        $outerProcessedFiles = $this->processedFiles;
        $this->processedFiles = [];
        try {
            $result = $callback();
            return [$result, $this->processedFiles];
        } finally {
            $this->processedFiles = $outerProcessedFiles;
        }
    }

    #[AsEventListener(identifier: 'json-page/record-processed-file')]
    public function __invoke(AfterFileProcessingEvent $event): void
    {
        if ($this->processedFiles !== null) {
            $this->processedFiles[] = $event->getProcessedFile();
        }
    }
}
