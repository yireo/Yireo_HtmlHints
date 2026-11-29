<?php

declare(strict_types=1);

namespace Yireo\HtmlHints\Test\Integration;

use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\App\State;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Cache;
use Magento\TestFramework\Fixture\Config as ConfigFixture;
use Magento\TestFramework\Request;
use Magento\TestFramework\TestCase\AbstractController;
use Yireo\HtmlHints\Config\Config;

#[AppArea('frontend')]
#[AppIsolation(true)]
#[Cache('full_page', false)]
class PageRequestTest extends AbstractController
{
    use DeveloperModeTrait;

    #[ConfigFixture(Config::XML_PATH_ENABLED, '1', 'store', 'default')]
    public function testHomepageContainsBalancedHintsAfterTheDoctype(): void
    {
        $this->useApplicationMode(State::MODE_DEVELOPER);

        $body = $this->dispatchHomepage();

        self::assertMatchesRegularExpression('/^\s*<!doctype html>/i', $body);
        self::assertStringContainsString('<!-- CONTAINER NAME: ', $body);

        preg_match_all('#<!-- BLOCK CLASS: [^>]*? / BLOCK NAME: ([^ ]*) / #', $body, $matches);
        $blockNames = $matches[1];
        self::assertNotEmpty($blockNames);
        foreach (array_count_values($blockNames) as $blockName => $count) {
            self::assertSame(
                $count,
                substr_count($body, '<!-- END BLOCK ' . $blockName . ' -->'),
                'END BLOCK comments of ' . $blockName
            );
        }

        preg_match_all('#<!-- CONTAINER NAME: ([^ ]+) -->#', $body, $matches);
        foreach (array_count_values($matches[1]) as $containerName => $count) {
            self::assertSame(
                $count,
                substr_count($body, '<!-- END CONTAINER NAME: ' . $containerName . ' -->'),
                'END CONTAINER NAME comments of ' . $containerName
            );
        }
    }

    #[ConfigFixture(Config::XML_PATH_ENABLED, '1', 'store', 'default')]
    public function testAjaxRequestHasNoHints(): void
    {
        $this->useApplicationMode(State::MODE_DEVELOPER);
        $request = $this->getRequest();
        self::assertInstanceOf(Request::class, $request);
        $request->getHeaders()->addHeaderLine('X-Requested-With', 'XMLHttpRequest');

        $this->assertBodyHasNoHints($this->dispatchHomepage());
    }

    #[ConfigFixture(Config::XML_PATH_ENABLED, '1', 'store', 'default')]
    public function testProductionModeHasNoHints(): void
    {
        $this->useApplicationMode(State::MODE_PRODUCTION);

        $this->assertBodyHasNoHints($this->dispatchHomepage());
    }

    #[ConfigFixture(Config::XML_PATH_ENABLED, '0', 'store', 'default')]
    public function testDisabledFlagHasNoHints(): void
    {
        $this->useApplicationMode(State::MODE_DEVELOPER);

        $this->assertBodyHasNoHints($this->dispatchHomepage());
    }

    protected function tearDown(): void
    {
        $this->removeSharedHintServices();
        parent::tearDown();
    }

    private function dispatchHomepage(): string
    {
        $this->dispatch('/');
        $response = $this->getResponse();
        self::assertInstanceOf(HttpResponse::class, $response);
        self::assertSame(200, $response->getHttpResponseCode());

        return (string)$response->getBody();
    }

    private function assertBodyHasNoHints(string $body): void
    {
        self::assertStringContainsString('</html>', $body);
        self::assertStringNotContainsString('<!-- BLOCK CLASS:', $body);
        self::assertStringNotContainsString('<!-- CONTAINER NAME:', $body);
    }
}
