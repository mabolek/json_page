<?php

declare(strict_types=1);

namespace Mabolek\JsonPage\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;

/**
 * TYPO3 can be configured to render pages even if the cHash is missing or wrong.
 */
final class UnverifiedParametersTest extends AbstractJsonPageTestCase
{
    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance['FE'] = [
            'pageNotFoundOnCHashError' => false,
            'cacheHash' => ['enforceValidation' => false],
        ];
        parent::setUp();
    }

    #[Test]
    public function publicUrlsDoNotSignUnverifiedParameters(): void
    {
        foreach (['&foo=bar', '&foo=bar&cHash=1234'] as $parameters) {
            $body = (string)$this->request(self::JSON_URL . $parameters)->getBody();
            self::assertStringContainsString('"records"', $body);
            self::assertStringNotContainsString('cHash', $body);
            self::assertStringNotContainsString('foo', $body);

            $html = (string)$this->request('https://example.com/?1=1' . $parameters)->getBody();
            self::assertStringContainsString('href="https://example.com/?type=1766580"', $html);
        }
    }
}
