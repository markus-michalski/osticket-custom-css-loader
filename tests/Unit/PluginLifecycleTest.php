<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Unit;

use CustomCssLoader\Tests\Mocks\MockOsTicket;
use CustomCssLoaderConfig;
use CustomCssLoaderPlugin;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Lifecycle as osTicket 1.17/1.18 drives it: enable() once on install,
 * pre_upgrade() whenever the plugin is loaded, bootstrap() on every request.
 */
class PluginLifecycleTest extends TestCase
{
    private string $baseDir;
    private string $cssDir;
    private string $errorLog;
    private string $previousErrorLog;
    private CustomCssLoaderPlugin $plugin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->baseDir = sys_get_temp_dir() . '/osticket-css-loader-lifecycle-' . uniqid();
        mkdir($this->baseDir, 0755, true);
        $this->cssDir = $this->baseDir . '/assets/custom/css';

        $this->errorLog = $this->baseDir . '/error.log';
        $this->previousErrorLog = (string) ini_get('error_log');
        ini_set('error_log', $this->errorLog);

        $this->plugin = new CustomCssLoaderPlugin();
        $this->plugin->setTestCssDirectory($this->cssDir);
        $this->plugin->setTestContext('staff');

        CustomCssLoaderPlugin::clearStaticState();
    }

    protected function tearDown(): void
    {
        ini_set('error_log', $this->previousErrorLog);
        CustomCssLoaderPlugin::clearStaticState();
        $this->removeDirectory($this->baseDir);

        parent::tearDown();
    }

    #[Test]
    public function bootstrapWithoutConfigObjectUsesTheDefaults(): void
    {
        mkdir($this->cssDir, 0755, true);
        file_put_contents($this->cssDir . '/my-staff.css', 'body {}');
        $this->plugin->setConfig(null);

        $this->plugin->bootstrap();

        $links = CustomCssLoaderPlugin::getCssLinkTags();
        $this->assertCount(1, $links);
        $this->assertStringContainsString('my-staff.css', $links[0]);
    }

    #[Test]
    public function configFormOffersOnlyTheEnableSwitch(): void
    {
        $options = (new CustomCssLoaderConfig())->getOptions();

        $this->assertSame(['enabled'], array_keys($options));
    }

    #[Test]
    public function upgradeCreatesNoDirectory(): void
    {
        // osTicket calls upgrade() on every page load, so it must not touch the filesystem
        $errors = [];

        $this->assertTrue($this->plugin->upgrade($errors));
        $this->assertDirectoryDoesNotExist($this->cssDir);
        $this->assertSame([], $errors);
        $this->assertFileDoesNotExist($this->errorLog);
    }

    #[Test]
    public function injectCssFilesWithoutConfigObjectUsesTheDefaults(): void
    {
        mkdir($this->cssDir, 0755, true);
        file_put_contents($this->cssDir . '/my-staff.css', 'body {}');
        $this->plugin->setConfig(null);
        $ost = new MockOsTicket();

        $this->plugin->injectCssFiles($ost);

        $this->assertCount(1, $ost->getExtraHeaders());
    }

    #[Test]
    public function onlyOneInstanceIsAllowed(): void
    {
        $this->assertFalse($this->plugin->isMultiInstance());
    }

    #[Test]
    public function enableCreatesTheInstanceDirectoryAndDemoFiles(): void
    {
        $this->assertTrue($this->plugin->enable());

        $this->assertSame(1, $this->plugin->getNumInstances());
        $this->assertFileExists($this->cssDir . '/custom-staff.css');
        $this->assertFileExists($this->cssDir . '/custom-client.css');
    }

    #[Test]
    public function enableDoesNotAddASecondInstance(): void
    {
        $this->plugin->enable();
        $this->plugin->enable();

        $this->assertSame(1, $this->plugin->getNumInstances());
    }

    #[Test]
    public function enableReportsAFailedInstanceInTheLog(): void
    {
        $this->plugin->failAddInstance(['name' => 'Name already in use']);

        $this->assertFalse($this->plugin->enable());
        $this->assertSame(0, $this->plugin->getNumInstances());
        $this->assertStringContainsString('Name already in use', (string) @file_get_contents($this->errorLog));
    }

    #[Test]
    public function enableNamesTheSettingsFormWhenNoErrorIsReported(): void
    {
        // osTicket returns false without errors when the config form does not validate
        $this->plugin->failAddInstance([]);

        $this->assertFalse($this->plugin->enable());
        $this->assertStringContainsString(
            'the settings form did not validate',
            (string) @file_get_contents($this->errorLog)
        );
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (array_diff(scandir($dir) ?: [], ['.', '..']) as $entry) {
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }
        rmdir($dir);
    }
}
