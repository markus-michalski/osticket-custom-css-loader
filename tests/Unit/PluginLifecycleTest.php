<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Unit;

use CustomCssLoader\Tests\Mocks\PluginConfig;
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
    public function bootstrapCreatesNoDirectory(): void
    {
        $this->plugin->bootstrap();

        $this->assertDirectoryDoesNotExist($this->cssDir);
    }

    #[Test]
    public function bootstrapWritesNoConfig(): void
    {
        $config = $this->plugin->getConfig();
        $this->assertInstanceOf(PluginConfig::class, $config);

        $this->plugin->bootstrap();

        $this->assertSame([], $config->getWrites());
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
    public function savingTheConfigFormDoesNotTriggerAnyUpdate(): void
    {
        // The form now only carries "enabled"; whatever it stores, the next
        // request must stay read-only
        $config = $this->plugin->getConfig();
        $this->assertInstanceOf(PluginConfig::class, $config);
        $config->set('enabled', false);
        $writesAfterSave = $config->getWrites();

        $this->plugin->bootstrap();

        $this->assertSame($writesAfterSave, $config->getWrites());
        $this->assertDirectoryDoesNotExist($this->cssDir);
    }

    #[Test]
    public function upgradeCreatesAMissingCssDirectory(): void
    {
        $errors = [];

        $this->assertTrue($this->plugin->upgrade($errors));
        $this->assertDirectoryExists($this->cssDir);
        $this->assertSame([], $errors);
    }

    #[Test]
    public function repeatedUpgradeLeavesExistingFilesAlone(): void
    {
        mkdir($this->cssDir, 0755, true);
        file_put_contents($this->cssDir . '/my-staff.css', 'body {}');

        $this->plugin->upgrade();
        $this->plugin->upgrade();

        $this->assertSame(['my-staff.css'], array_values(array_diff(scandir($this->cssDir) ?: [], ['.', '..'])));
        $this->assertSame('body {}', file_get_contents($this->cssDir . '/my-staff.css'));
    }

    #[Test]
    public function upgradeWritesNoConfig(): void
    {
        $config = $this->plugin->getConfig();
        $this->assertInstanceOf(PluginConfig::class, $config);

        $this->plugin->upgrade();

        $this->assertSame([], $config->getWrites());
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
    public function enableWritesNoConfig(): void
    {
        $config = $this->plugin->getConfig();
        $this->assertInstanceOf(PluginConfig::class, $config);

        $this->plugin->enable();

        $this->assertSame([], $config->getWrites());
    }

    #[Test]
    public function enableReportsAFailedInstanceInTheLog(): void
    {
        $this->plugin->failAddInstance(['name' => 'Name already in use']);

        $this->assertFalse($this->plugin->enable());
        $this->assertSame(0, $this->plugin->getNumInstances());
        $this->assertStringContainsString('Name already in use', (string) @file_get_contents($this->errorLog));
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
