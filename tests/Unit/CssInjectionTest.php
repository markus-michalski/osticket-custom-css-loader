<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Unit;

use CustomCssLoader\Tests\Doubles\TestContextDetector;
use CustomCssLoader\CssLoaderOrchestrator;
use CustomCssLoader\Discovery\CssFileInfo;
use CustomCssLoader\Discovery\FilesystemCssDiscovery;
use CustomCssLoader\Injection\OutputBufferInjectionStrategy;
use CustomCssLoader\Rendering\HtmlCssRenderer;
use CustomCssLoaderPlugin;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests for rendering the link tags and injecting them into the page
 */
class CssInjectionTest extends TestCase
{
    private const PAGE = '<!DOCTYPE html><html><head><title>Test</title></head><body></body></html>';

    private string $testDir;
    private CustomCssLoaderPlugin $plugin;

    protected function setUp(): void
    {
        parent::setUp();

        // Create temporary test directory
        $this->testDir = sys_get_temp_dir() . '/osticket-css-loader-test-' . uniqid();
        mkdir($this->testDir, 0755, true);

        $this->plugin = new CustomCssLoaderPlugin();
        $this->plugin->setDiscoveryService(new FilesystemCssDiscovery($this->testDir));

        CustomCssLoaderPlugin::clearStaticState();
    }

    protected function tearDown(): void
    {
        // Clean up test directory
        $this->removeDirectory($this->testDir);

        CustomCssLoaderPlugin::clearStaticState();

        parent::tearDown();
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $files = array_diff(scandir($dir) ?: [], ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }
        rmdir($dir);
    }

    private function createTestFile(string $filename, string $content = '/* test */'): void
    {
        file_put_contents($this->testDir . '/' . $filename, $content);
    }

    /**
     * Bootstrap the plugin in the given context and pass a page through the buffer callback.
     */
    private function renderPage(?string $context): string
    {
        $this->plugin->setContextDetector(new TestContextDetector($context));
        $this->plugin->bootstrap();

        return custom_css_loader_ob_callback(self::PAGE);
    }

    private function newOrchestrator(): CssLoaderOrchestrator
    {
        return new CssLoaderOrchestrator(
            new TestContextDetector('staff'),
            new FilesystemCssDiscovery($this->testDir),
            new HtmlCssRenderer('/assets/custom/css'),
            new OutputBufferInjectionStrategy()
        );
    }

    #[Test]
    public function injectsStaffCssInStaffContext(): void
    {
        $this->createTestFile('my-staff-theme.css');
        $this->createTestFile('client-portal.css');

        $page = $this->renderPage('staff');

        $this->assertStringContainsString('my-staff-theme.css', $page);
        $this->assertStringNotContainsString('client-portal.css', $page);
    }

    #[Test]
    public function injectsClientCssInClientContext(): void
    {
        $this->createTestFile('my-staff-theme.css');
        $this->createTestFile('client-portal.css');

        $page = $this->renderPage('client');

        $this->assertStringContainsString('client-portal.css', $page);
        $this->assertStringNotContainsString('my-staff-theme.css', $page);
    }

    #[Test]
    public function doesNotInjectWhenDisabled(): void
    {
        $this->createTestFile('test-staff.css');
        $this->plugin->getConfig()?->set('enabled', false);

        $this->assertSame(self::PAGE, $this->renderPage('staff'));
    }

    #[Test]
    public function doesNotInjectInUndefinedContext(): void
    {
        $this->createTestFile('test-staff.css');
        $this->createTestFile('test-client.css');

        // No context (API/CLI)
        $this->assertSame(self::PAGE, $this->renderPage(null));
    }

    #[Test]
    public function injectsMultipleCssFiles(): void
    {
        $this->createTestFile('staff-theme-1.css');
        $this->createTestFile('staff-theme-2.css');
        $this->createTestFile('my-staff-overrides.css');

        $page = $this->renderPage('staff');

        $this->assertSame(3, substr_count($page, '<link rel="stylesheet"'));
    }

    #[Test]
    public function linksPointBelowTheRootPathWithTheFileTime(): void
    {
        $this->createTestFile('test-staff.css');
        touch($this->testDir . '/test-staff.css', 1700000000);

        $page = $this->renderPage('staff');

        $this->assertStringContainsString('href="/assets/custom/css/test-staff.css?v=1700000000"', $page);
    }

    #[Test]
    public function callbackLeavesThePageAloneWithoutBootstrap(): void
    {
        $this->createTestFile('test-staff.css');

        $this->assertSame(self::PAGE, custom_css_loader_ob_callback(self::PAGE));
    }

    // ========== Services ==========

    #[Test]
    public function rendererProducesValidHtml(): void
    {
        $renderer = new HtmlCssRenderer('/assets/custom/css');

        $fileInfo = new CssFileInfo(
            path: '/path/to/staff-theme.css',
            filename: 'staff-theme.css',
            mtime: 1234567890
        );

        $html = $renderer->render($fileInfo);

        $this->assertStringContainsString('<link rel="stylesheet"', $html);
        $this->assertStringContainsString('href="/assets/custom/css/staff-theme.css?v=1234567890"', $html);
    }

    #[Test]
    public function rendererOmitsTheVersionWithoutFileTime(): void
    {
        $renderer = new HtmlCssRenderer('/assets/custom/css/');

        $html = $renderer->render(new CssFileInfo('/path/to/staff-theme.css', 'staff-theme.css', 0));

        $this->assertSame('<link rel="stylesheet" href="/assets/custom/css/staff-theme.css">', $html);
    }

    #[Test]
    public function rendererBlocksInvalidFilename(): void
    {
        $renderer = new HtmlCssRenderer('/assets/custom/css');

        // Filename with special chars - should be blocked by security validation
        $fileInfo = new CssFileInfo(
            path: '/path/to/staff"theme.css',
            filename: 'staff"theme.css',
            mtime: 1234567890
        );

        $html = $renderer->render($fileInfo);

        // Invalid filename should return empty string (defense-in-depth)
        $this->assertEmpty($html);
    }

    #[Test]
    public function rendererEscapesTheBaseUrl(): void
    {
        $renderer = new HtmlCssRenderer('/support "x"/assets/custom/css');

        $html = $renderer->render(new CssFileInfo('/path/to/staff-theme.css', 'staff-theme.css', 1));

        $this->assertStringContainsString('href="/support &quot;x&quot;/assets/custom/css/staff-theme.css?v=1"', $html);
    }

    #[Test]
    public function outputBufferInjectionStrategyInjectsBeforeHead(): void
    {
        $strategy = new OutputBufferInjectionStrategy();

        $cssLinks = ['<link rel="stylesheet" href="/test.css">'];

        $result = $strategy->inject(self::PAGE, $cssLinks);

        $this->assertStringContainsString('<!-- Custom CSS Loader Plugin -->', $result);
        $this->assertStringContainsString('<link rel="stylesheet" href="/test.css">', $result);
        $this->assertStringContainsString('<!-- /Custom CSS Loader Plugin -->', $result);
    }

    #[Test]
    public function outputBufferInjectionReturnsUnmodifiedIfNoHead(): void
    {
        $strategy = new OutputBufferInjectionStrategy();

        $buffer = 'No HTML here, just text';
        $cssLinks = ['<link rel="stylesheet" href="/test.css">'];

        $result = $strategy->inject($buffer, $cssLinks);

        $this->assertEquals($buffer, $result);
    }

    #[Test]
    public function outputBufferInjectionReturnsUnmodifiedIfEmpty(): void
    {
        $strategy = new OutputBufferInjectionStrategy();

        $result = $strategy->inject(self::PAGE, []);

        $this->assertEquals(self::PAGE, $result);
    }

    #[Test]
    public function orchestratorPreparesAndInjects(): void
    {
        $this->createTestFile('staff-theme.css');

        $orchestrator = $this->newOrchestrator();

        // Prepare CSS
        $orchestrator->prepare();

        $this->assertTrue($orchestrator->isPrepared());
        $this->assertCount(1, $orchestrator->getPendingCssLinks());

        // Inject into buffer
        $result = $orchestrator->injectIntoBuffer(self::PAGE);

        $this->assertStringContainsString('staff-theme.css', $result);
    }

    #[Test]
    public function orchestratorPreparesNothingWithoutMatchingFiles(): void
    {
        $this->createTestFile('test-client.css');

        $orchestrator = $this->newOrchestrator();
        $orchestrator->prepare();

        $this->assertFalse($orchestrator->isPrepared());
        $this->assertSame(self::PAGE, $orchestrator->injectIntoBuffer(self::PAGE));
    }

    #[Test]
    public function orchestratorClearsState(): void
    {
        $this->createTestFile('staff-theme.css');

        $orchestrator = $this->newOrchestrator();

        $orchestrator->prepare();
        $this->assertTrue($orchestrator->isPrepared());

        $orchestrator->clear();
        $this->assertFalse($orchestrator->isPrepared());
        $this->assertEmpty($orchestrator->getPendingCssLinks());
    }
}
