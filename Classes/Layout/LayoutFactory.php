<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Layout;

use TYPO3\CMS\Backend\View\BackendLayout\BackendLayout;
use TYPO3\CMS\Backend\View\BackendLayout\DataProviderCollection;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Page\PageLayoutResolver;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Frontend\Page\PageInformation;

/**
 * Reads the backend layout of a page, including the grid. The PageLayout object in the
 * PageInformation only knows the content areas, but not how they are arranged.
 */
final readonly class LayoutFactory
{
    public function __construct(
        private PageLayoutResolver $pageLayoutResolver,
        private DataProviderCollection $dataProviderCollection,
        private LanguageServiceFactory $languageServiceFactory,
    ) {}

    public function create(PageInformation $pageInformation, SiteLanguage $language): ?Layout
    {
        $identifier = $this->pageLayoutResolver->getLayoutIdentifierForPage(
            $pageInformation->getPageRecord(),
            $pageInformation->getRootLine(),
        );
        // The option "none" of the page properties
        if ($identifier === 'none') {
            return null;
        }
        $backendLayout = $this->dataProviderCollection->getBackendLayout($identifier, $pageInformation->getId());
        if ($backendLayout === null) {
            return null;
        }

        $languageService = $this->languageServiceFactory->createFromSiteLanguage($language);
        return new Layout(
            identifier: $identifier,
            title: $languageService->sL($backendLayout->getTitle()),
            contentPageUid: $pageInformation->getContentFromPid(),
            recordUid: ctype_digit($identifier) ? (int)$identifier : null,
            areas: $this->createAreas($backendLayout, $languageService),
        );
    }

    /**
     * Cells are placed like in an HTML table: A cell that spans several rows moves the
     * cells of the following rows to the right.
     *
     * @return list<LayoutArea>
     */
    private function createAreas(BackendLayout $backendLayout, LanguageService $languageService): array
    {
        $areas = [];
        $occupied = [];
        $row = 0;
        $rows = $backendLayout->getStructure()['__config']['backend_layout.']['rows.'] ?? [];
        // Same order as in the page module
        ksort($rows);
        foreach ($rows as $rowConfiguration) {
            $row++;
            $column = 1;
            foreach ($rowConfiguration['columns.'] ?? [] as $cell) {
                while (isset($occupied[$row][$column])) {
                    $column++;
                }
                $rowSpan = max(1, (int)($cell['rowspan'] ?? 1));
                $columnSpan = max(1, (int)($cell['colspan'] ?? 1));
                for ($rowOffset = 0; $rowOffset < $rowSpan; $rowOffset++) {
                    for ($columnOffset = 0; $columnOffset < $columnSpan; $columnOffset++) {
                        $occupied[$row + $rowOffset][$column + $columnOffset] = true;
                    }
                }
                // Cells without colPos are placeholders
                if (($cell['colPos'] ?? '') !== '') {
                    $colPos = (int)$cell['colPos'];
                    $areas[] = new LayoutArea(
                        // Same fallback as TYPO3\CMS\Frontend\Content\ContentAreaResolver
                        identifier: (string)($cell['identifier'] ?? '') ?: md5($backendLayout->getIdentifier() . $colPos),
                        name: $languageService->sL((string)($cell['name'] ?? '')),
                        colPos: $colPos,
                        row: $row,
                        column: $column,
                        rowSpan: $rowSpan,
                        columnSpan: $columnSpan,
                    );
                }
                $column += $columnSpan;
            }
        }
        return $areas;
    }
}
