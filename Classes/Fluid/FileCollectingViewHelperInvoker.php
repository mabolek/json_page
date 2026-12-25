<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Fluid;

use Mabolek\JsonPage\Collection\FileVariant;
use Mabolek\JsonPage\Collection\RenderedFieldCollection;
use Mabolek\JsonPage\Collection\RenderedFile;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\ProcessedFile;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Fluid\ViewHelpers\ImageViewHelper;
use TYPO3\CMS\Fluid\ViewHelpers\MediaViewHelper;
use TYPO3\CMS\Fluid\ViewHelpers\Uri\ImageViewHelper as ImageUriViewHelper;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3Fluid\Fluid\Core\Exception as FluidException;
use TYPO3Fluid\Fluid\Core\Parser\SyntaxTree\NodeInterface;
use TYPO3Fluid\Fluid\Core\Rendering\RenderingContextInterface;
use TYPO3Fluid\Fluid\Core\ViewHelper\ViewHelperInterface;
use TYPO3Fluid\Fluid\Core\ViewHelper\ViewHelperInvoker;

/**
 * Observes f:image, f:uri.image, and f:media, because they do not dispatch events that know
 * the file reference. Never changes the rendered output.
 *
 * Only used while the JSON is generated. See FileCollectingViewFactory.
 */
final class FileCollectingViewHelperInvoker extends ViewHelperInvoker
{
    /**
     * ViewHelpers and the argument that holds the file
     */
    private const FILE_ARGUMENTS = [
        ImageViewHelper::class => 'image',
        ImageUriViewHelper::class => 'image',
        MediaViewHelper::class => 'file',
    ];

    public function __construct(
        private readonly ProcessedFileRecorder $processedFileRecorder,
        private readonly ResourceFactory $resourceFactory,
    ) {}

    /**
     * @param array<string, mixed> $arguments
     */
    public function invoke(
        string|ViewHelperInterface $viewHelperClassNameOrInstance,
        array $arguments,
        RenderingContextInterface $renderingContext,
        ?\Closure $renderChildrenClosure = null,
    ): mixed {
        $className = is_object($viewHelperClassNameOrInstance) ? $viewHelperClassNameOrInstance::class : $viewHelperClassNameOrInstance;
        if (!isset(self::FILE_ARGUMENTS[$className])) {
            return parent::invoke($viewHelperClassNameOrInstance, $arguments, $renderingContext, $renderChildrenClosure);
        }

        try {
            // Templates that are not compiled yet pass nodes. Evaluate them only once.
            $arguments = array_map(
                static fn(mixed $value): mixed => $value instanceof NodeInterface ? $value->evaluate($renderingContext) : $value,
                $arguments,
            );
        } catch (FluidException) {
            // Fails again, but with the error handling of Fluid
            return parent::invoke($viewHelperClassNameOrInstance, $arguments, $renderingContext, $renderChildrenClosure);
        }

        [$output, $processedFiles] = $this->processedFileRecorder->record(
            fn(): mixed => parent::invoke($viewHelperClassNameOrInstance, $arguments, $renderingContext, $renderChildrenClosure),
        );
        // There is no output if the file is missing
        if ((string)$output !== '') {
            $this->collect($className, $arguments, $processedFiles, $renderingContext);
        }
        return $output;
    }

    /**
     * @param array<string, mixed> $arguments
     * @param list<ProcessedFile> $processedFiles
     */
    private function collect(string $className, array $arguments, array $processedFiles, RenderingContextInterface $renderingContext): void
    {
        $request = $renderingContext->hasAttribute(ServerRequestInterface::class)
            ? $renderingContext->getAttribute(ServerRequestInterface::class)
            : null;
        $collection = $request?->getAttribute(RenderedFieldCollection::REQUEST_ATTRIBUTE);
        if (!$collection instanceof RenderedFieldCollection) {
            return;
        }

        $file = $this->resolveFile($arguments[self::FILE_ARGUMENTS[$className]] ?? null, $arguments, $processedFiles);
        // Files that are not indexed are not records
        if ($file === null || ($file instanceof File && $file->getUid() === 0)) {
            return;
        }

        $cropVariant = $this->getUsedCropVariant($file, $arguments);
        $variants = array_map(
            static fn(ProcessedFile $processedFile): ?FileVariant => FileVariant::fromFile($processedFile, $cropVariant),
            $processedFiles,
        );
        if ($processedFiles === []) {
            // Videos and audio are delivered as they are
            $variants[] = FileVariant::fromFile($file);
        }
        $variants = array_values(array_filter($variants));
        if ($variants === []) {
            return;
        }

        $referenceFields = [];
        // The other cases do not result in an image tag
        if ($file instanceof FileReference && $className !== ImageUriViewHelper::class && $processedFiles !== []) {
            $referenceFields = $this->getRenderedReferenceFields($file, $arguments);
        }

        $context = $request->getAttribute('currentContentObject');
        $collection->addFile(
            RenderedFile::create($file, $variants, $referenceFields),
            $context instanceof ContentObjectRenderer ? $context : null,
        );
    }

    /**
     * @param array<string, mixed> $arguments
     * @param list<ProcessedFile> $processedFiles
     */
    private function resolveFile(mixed $file, array $arguments, array $processedFiles): File|FileReference|null
    {
        // Extbase model
        if (is_object($file) && is_callable([$file, 'getOriginalResource'])) {
            $file = $file->getOriginalResource();
        }
        if ($file instanceof File || $file instanceof FileReference) {
            return $file;
        }
        // The argument "src" can hold the UID of a file reference
        $source = (string)($arguments['src'] ?? '');
        if (($arguments['treatIdAsReference'] ?? false) && ctype_digit($source)) {
            return $this->resourceFactory->getFileReferenceObject((int)$source);
        }
        // Otherwise, "src" holds the UID or path of a file
        return isset($processedFiles[0]) ? $processedFiles[0]->getOriginalFile() : null;
    }

    /**
     * Templates can ask for crop variants that do not exist. The image is not cropped in that case.
     *
     * @param array<string, mixed> $arguments
     */
    private function getUsedCropVariant(File|FileReference $file, array $arguments): ?string
    {
        // The template provides its own crop area
        if (!$file instanceof FileReference || isset($arguments['crop'])) {
            return null;
        }
        $cropVariant = (string)($arguments['cropVariant'] ?? '') ?: 'default';
        $cropVariants = json_decode((string)$file->getProperty('crop'), true);
        return is_array($cropVariants) && isset($cropVariants[$cropVariant]) ? $cropVariant : null;
    }

    /**
     * The ViewHelpers use these fields, unless the template provides another value.
     *
     * @param array<string, mixed> $arguments
     * @return array<string, string>
     */
    private function getRenderedReferenceFields(FileReference $fileReference, array $arguments): array
    {
        $fields = [];
        if (!isset($arguments['alt'])) {
            $fields['alternative'] = $fileReference->getAlternative();
        }
        if (!isset($arguments['title']) && trim($fileReference->getTitle()) !== '') {
            $fields['title'] = $fileReference->getTitle();
        }
        return $fields;
    }
}
