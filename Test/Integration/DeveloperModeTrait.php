<?php

declare(strict_types=1);

namespace Yireo\HtmlHints\Test\Integration;

use Magento\Framework\App\State;
use Magento\PageCache\Model\Config as PageCacheConfig;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager;
use Yireo\HtmlHints\Config\Config;
use Yireo\HtmlHints\Observer\AddAdditionalDataObserver;
use Yireo\HtmlHints\Observer\AddHtmlHintsObserver;
use Yireo\HtmlHints\Plugin\AddContainerHintsPlugin;
use Yireo\HtmlHints\Plugin\DisableFullPageCachePlugin;
use Yireo\HtmlHints\Plugin\EnableHintsDuringRenderPlugin;
use Yireo\HtmlHints\Plugin\SuspendHintsDuringEmailPlugin;
use Yireo\HtmlHints\Util\HintGuard;
use Yireo\HtmlHints\Util\RenderState;

trait DeveloperModeTrait
{
    private function useApplicationMode(string $mode): void
    {
        $this->removeSharedHintServices();
        $objectManager = $this->getTestObjectManager();
        $state = $this->createMock(State::class);
        $state->method('getMode')->willReturn($mode);
        $config = $objectManager->create(Config::class, ['appState' => $state]);
        $objectManager->addSharedInstance($config, Config::class);
    }

    private function removeSharedHintServices(): void
    {
        $objectManager = $this->getTestObjectManager();
        foreach ([
            AddAdditionalDataObserver::class,
            AddHtmlHintsObserver::class,
            AddContainerHintsPlugin::class,
            DisableFullPageCachePlugin::class,
            EnableHintsDuringRenderPlugin::class,
            SuspendHintsDuringEmailPlugin::class,
            PageCacheConfig::class,
            HintGuard::class,
            RenderState::class,
            Config::class,
        ] as $class) {
            $objectManager->removeSharedInstance($class);
        }
    }

    private function getTestObjectManager(): ObjectManager
    {
        $objectManager = Bootstrap::getObjectManager();
        if (!$objectManager instanceof ObjectManager) {
            self::fail('Expected the Magento integration test object manager.');
        }

        return $objectManager;
    }
}
