<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Fluid;

use Mabolek\JsonPage\Collection\RenderedFieldCollection;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Core\View\ViewInterface;
use TYPO3\CMS\Fluid\View\FluidViewAdapter;

/**
 * Makes Fluid views collect the files they render, but only while the JSON is generated.
 */
#[AsDecorator(ViewFactoryInterface::class)]
final readonly class FileCollectingViewFactory implements ViewFactoryInterface
{
    public function __construct(
        private ViewFactoryInterface $viewFactory,
        private ProcessedFileRecorder $processedFileRecorder,
        private ResourceFactory $resourceFactory,
    ) {}

    public function create(ViewFactoryData $data): ViewInterface
    {
        $view = $this->viewFactory->create($data);
        if ($view instanceof FluidViewAdapter
            && $data->request?->getAttribute(RenderedFieldCollection::REQUEST_ATTRIBUTE) instanceof RenderedFieldCollection
        ) {
            $view->getRenderingContext()->setViewHelperInvoker(
                new FileCollectingViewHelperInvoker($this->processedFileRecorder, $this->resourceFactory),
            );
        }
        return $view;
    }
}
