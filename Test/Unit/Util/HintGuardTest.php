<?php

declare(strict_types=1);

namespace Yireo\HtmlHints\Test\Unit\Util;

use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\HtmlHints\Config\Config;
use Yireo\HtmlHints\Util\HintGuard;
use Yireo\HtmlHints\Util\RenderState;

class HintGuardTest extends TestCase
{
    #[DataProvider('requestStates')]
    public function testIsEnabledRequiresEnabledConfigAndNonAjaxRequest(
        bool $enabled,
        bool $ajax,
        bool $expected
    ): void {
        $layout = $this->createMock(LayoutInterface::class);
        $guard = $this->createGuard($layout, $enabled, $ajax);

        $this->assertSame($expected, $guard->isEnabled());
        $this->assertSame($expected, $guard->allows($layout, '<div>x</div>'));
    }

    /**
     * @return array<string, array{bool, bool, bool}>
     */
    public static function requestStates(): array
    {
        return [
            'enabled, non-Ajax' => [true, false, true],
            'enabled, Ajax' => [true, true, false],
            'disabled, non-Ajax' => [false, false, false],
            'disabled, Ajax' => [false, true, false],
        ];
    }

    public function testAllowsOnlyTheSharedLayoutInstance(): void
    {
        $layout = $this->createMock(LayoutInterface::class);
        $differentLayout = $this->createMock(LayoutInterface::class);
        $guard = $this->createGuard($layout, true, false);

        $this->assertFalse($guard->allows($differentLayout, '<div>x</div>'));
        $this->assertFalse($guard->allows(null, '<div>x</div>'));
    }

    #[DataProvider('htmlValues')]
    public function testAllowsOnlyHtmlStartingWithATag(mixed $html, bool $expected): void
    {
        $layout = $this->createMock(LayoutInterface::class);
        $guard = $this->createGuard($layout, true, false);

        $this->assertSame($expected, $guard->allows($layout, $html));
    }

    /**
     * @return array<string, array{mixed, bool}>
     */
    public static function htmlValues(): array
    {
        return [
            'non-string' => [42, false],
            'null' => [null, false],
            'empty string' => ['', false],
            'whitespace' => [" \t\r\n", false],
            'plain text' => ['text', false],
            'HTML comment' => ['<!-- c -->', false],
            'doctype' => ['<!doctype html><html></html>', false],
            'closing tag' => ['</div>', false],
            'space after bracket' => ['< div>', false],
            'digit after bracket' => ['<1>', false],
            'end block hint' => ['<!-- END BLOCK x -->', false],
            'HTML element' => ['<div>x</div>', true],
            'paragraph' => ['<p>x</p>', true],
            'link' => ['<a href="#">x</a>', true],
            'heading' => ['<h1>x</h1>', true],
            'uppercase element' => ['<DIV>x</DIV>', true],
            'custom element' => ['<x-foo></x-foo>', true],
            'leading whitespace' => ["\n\t <div>x</div>", true],
            'leading null byte' => ["\x00<div>x</div>", true],
            'block hint' => ['<!-- BLOCK CLASS: X / BLOCK NAME: x --><div>x</div><!-- END BLOCK x -->', true],
            'container hint' => ['<!-- CONTAINER NAME: x --><div>x</div><!-- END CONTAINER NAME: x -->', true],
            'indented block hint' => ["\n  <!-- BLOCK CLASS: X / BLOCK NAME: x --><div>x</div>", true],
        ];
    }

    public function testTreatsNonHttpRequestsAsNonAjax(): void
    {
        $layout = $this->createMock(LayoutInterface::class);
        $state = new RenderState();
        $state->startRendering();
        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->willReturn(true);
        $guard = new HintGuard($config, $this->createMock(RequestInterface::class), $layout, $state);

        $this->assertTrue($guard->isEnabled());
        $this->assertTrue($guard->allows($layout, '<div>x</div>'));
    }

    public function testDeniesHintsOutsideAResultRender(): void
    {
        $layout = $this->createMock(LayoutInterface::class);
        $guard = $this->createGuard($layout, true, false, new RenderState());

        $this->assertTrue($guard->isEnabled());
        $this->assertFalse($guard->allows($layout, '<div>x</div>'));
    }

    public function testDeniesHintsWhileRenderingIsSuspended(): void
    {
        $layout = $this->createMock(LayoutInterface::class);
        $state = new RenderState();
        $state->startRendering();
        $guard = $this->createGuard($layout, true, false, $state);

        $this->assertTrue($guard->allows($layout, '<div>x</div>'));

        $state->suspend();
        $this->assertFalse($guard->allows($layout, '<div>x</div>'));

        $state->resume();
        $this->assertTrue($guard->allows($layout, '<div>x</div>'));
    }

    private function createGuard(
        LayoutInterface $layout,
        bool $enabled,
        bool $ajax,
        ?RenderState $state = null
    ): HintGuard {
        if ($state === null) {
            $state = new RenderState();
            $state->startRendering();
        }

        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->willReturn($enabled);

        $request = $this->createMock(Http::class);
        $request->method('isAjax')->willReturn($ajax);

        return new HintGuard($config, $request, $layout, $state);
    }
}
