<?php

declare(strict_types=1);

namespace Yireo\HtmlHints\Test\Integration;

use Magento\Email\Model\Template;
use Magento\Framework\App\State;
use Magento\Framework\App\TemplateTypesInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\View\Element\Text;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Config as ConfigFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;
use Yireo\HtmlHints\Config\Config;
use Yireo\HtmlHints\Util\RenderState;

#[AppArea('frontend')]
#[AppIsolation(true)]
#[DbIsolation(true)]
class EmailRenderingTest extends TestCase
{
    use DeveloperModeTrait;

    private const TEMPLATE_TEXT = <<<'TEXT'
<p>Email</p>{{block class="Magento\\Framework\\View\\Element\\Text" text="<div>email block</div>"}}
TEXT;

    #[ConfigFixture(Config::XML_PATH_ENABLED, '1', 'store', 'default')]
    public function testEmailTemplateBlocksHaveNoHintsDuringPageRendering(): void
    {
        if (false === $this->getTestObjectManager()->get(ModuleManager::class)->isEnabled('Magento_Email')) {
            self::markTestSkipped('Magento_Email is not enabled');
        }

        $this->useApplicationMode(State::MODE_DEVELOPER);
        $objectManager = $this->getTestObjectManager();
        $template = $objectManager->create(Template::class);
        $template->setTemplateCode('yireo_html_hints_test_' . uniqid());
        $template->setTemplateSubject('HTML hints test');
        $template->setTemplateText(self::TEMPLATE_TEXT);
        $template->setTemplateType(TemplateTypesInterface::TYPE_HTML);
        $template->save();

        $emailTemplate = $objectManager->create(Template::class);
        $emailTemplate->setId($template->getId());
        $state = $objectManager->get(RenderState::class);
        $state->startRendering();
        try {
            $email = (string)$emailTemplate->processTemplate();
            self::assertTrue($state->isActive());
            $pageBlock = $objectManager->get(LayoutInterface::class)->createBlock(Text::class, 'test.page.block');
            self::assertInstanceOf(Text::class, $pageBlock);
            $pageBlock->setText('<div>page block</div>');
            $page = $pageBlock->toHtml();
        } finally {
            $state->stopRendering();
        }

        self::assertStringContainsString('<div>email block</div>', $email);
        self::assertStringNotContainsString('<!-- BLOCK CLASS:', $email);
        self::assertStringContainsString('<div>page block</div><!-- END BLOCK test.page.block -->', $page);
    }

    protected function tearDown(): void
    {
        $this->removeSharedHintServices();
        parent::tearDown();
    }
}
