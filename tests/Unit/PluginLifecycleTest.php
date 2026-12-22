<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Unit;

use CustomCssLoader\Tests\Doubles\TestContextDetector;
use CustomCssLoader\CssLoaderOrchestrator;
use CustomCssLoader\Discovery\FilesystemCssDiscovery;
use CustomCssLoader\Injection\InjectionStrategyInterface;
use CustomCssLoader\Rendering\HtmlCssRenderer;
use CustomCssLoaderPlugin;
use CustomCssLoader\Tests\Support\PluginProcess;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Lifecycle as osTicket 1.17/1.18 drives it: enable() once on install,
 * pre_upgrade() whenever the plugin is loaded, bootstrap() on every request.
 */
class PluginLifecycleTest extends TestCase
{
    use PluginProcess;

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
        $this->plugin->setDiscoveryService(new FilesystemCssDiscovery($this->cssDir));
        $this->plugin->setContextDetector(new TestContextDetector('staff'));

        CustomCssLoaderPlugin::clearStaticState();
    }

    protected function tearDown(): void
    {
        ini_set('error_log', $this->previousErrorLog);
        CustomCssLoaderPlugin::clearStaticState();
        $this->remove($this->baseDir);

        parent::tearDown();
    }

    #[Test]
    public function bootstrapWithoutConfigObjectUsesTheDefaults(): void
    {
        mkdir($this->cssDir, 0755, true);
        file_put_contents($this->cssDir . '/my-staff.css', 'body {}');
        $this->plugin->setConfig(null);

        $this->plugin->bootstrap();

        $page = custom_css_loader_ob_callback('<html><head></head><body></body></html>');
        $this->assertSame(1, substr_count($page, '<link rel="stylesheet"'));
        $this->assertStringContainsString('my-staff.css', $page);
    }

    /**
     * @return array<string, array{mixed, bool}> stored value of "enabled", CSS injected
     */
    public static function enabledValues(): array
    {
        return [
            'not stored yet' => [null, true],
            'true' => [true, true],
            'stored as 1' => [1, true],
            'stored as "1"' => ['1', true],
            'false' => [false, false],
            'stored as 0' => [0, false],
            'stored as "0"' => ['0', false],
            'stored as empty string' => ['', false],
        ];
    }

    #[Test]
    #[DataProvider('enabledValues')]
    public function theEnabledSettingDecidesWhetherCssIsInjected(mixed $stored, bool $injected): void
    {
        mkdir($this->cssDir, 0755, true);
        file_put_contents($this->cssDir . '/my-staff.css', 'body {}');
        $this->plugin->getConfig()?->set('enabled', $stored);

        $this->plugin->bootstrap();

        $page = custom_css_loader_ob_callback('<html><head></head><body></body></html>');
        $this->assertSame($injected, str_contains($page, 'my-staff.css'));
    }

    /**
     * @return array<string, array{bool, bool}> "enabled" of the first and second instance
     */
    public static function twoInstances(): array
    {
        return [
            'enabled, then disabled' => [true, false],
            'disabled, then enabled' => [false, true],
        ];
    }

    #[Test]
    #[DataProvider('twoInstances')]
    public function oneEnabledInstanceIsEnoughWhateverTheOrder(bool $first, bool $second): void
    {
        // osTicket calls bootstrap() on the same object once per active instance. Installations
        // from before the single-instance limit can have more than one.
        mkdir($this->cssDir, 0755, true);
        file_put_contents($this->cssDir . '/my-staff.css', 'body {}');

        foreach ([$first, $second] as $enabled) {
            $this->plugin->getConfig()?->set('enabled', $enabled);
            $this->plugin->bootstrap();
        }

        $page = custom_css_loader_ob_callback('<html><head></head><body></body></html>');
        $this->assertSame(1, substr_count($page, 'my-staff.css'));
    }

    #[Test]
    public function theBufferCallbackKeepsThePageWhenInjectionThrows(): void
    {
        $strategy = new class () implements InjectionStrategyInterface {
            public function inject(string $buffer, array $cssLinks): string
            {
                throw new \RuntimeException('injection broke');
            }
        };
        $orchestrator = new CssLoaderOrchestrator(
            new TestContextDetector('staff'),
            new FilesystemCssDiscovery($this->cssDir),
            new HtmlCssRenderer('/assets/custom/css'),
            $strategy
        );
        // The plugin always injects with its own strategy, so put the orchestrator in place
        (new \ReflectionProperty(CustomCssLoaderPlugin::class, 'preparedOrchestrator'))
            ->setValue(null, $orchestrator);

        $page = '<html><head></head><body></body></html>';

        // In two pieces: the first one is no longer in PHP's buffer when the injection fails
        $sent = custom_css_loader_ob_callback('<html><head></head>', PHP_OUTPUT_HANDLER_START)
            . custom_css_loader_ob_callback('<body></body></html>', PHP_OUTPUT_HANDLER_FINAL);

        $this->assertSame($page, $sent);
        $this->assertStringContainsString(
            'Output buffer callback failed: injection broke',
            (string) @file_get_contents($this->errorLog)
        );
    }

    #[Test]
    public function enableTouchesNoFilesWhenTheCssDirectoryIsUnknown(): void
    {
        $this->plugin->setDiscoveryService(new FilesystemCssDiscovery(''));

        error_clear_last();

        $this->assertTrue($this->plugin->enable());

        $this->assertSame(1, $this->plugin->getNumInstances());
        // A silenced mkdir() or copy() would still show up here
        $this->assertNull(error_get_last());
        // Without the guard this would mkdir('') and copy the demo files to /
        $this->assertFileDoesNotExist($this->errorLog);
    }

    #[Test]
    public function bootstrapInAnUnknownContextInjectsNothing(): void
    {
        mkdir($this->cssDir, 0755, true);
        file_put_contents($this->cssDir . '/my-staff.css', 'body {}');
        $this->plugin->setContextDetector(new TestContextDetector(null));

        $this->plugin->bootstrap();

        $page = '<html><head></head><body></body></html>';
        $this->assertSame($page, custom_css_loader_ob_callback($page));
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
    public function enableKeepsExistingCssFilesAndAddsNoDemoFiles(): void
    {
        mkdir($this->cssDir, 0755, true);
        file_put_contents($this->cssDir . '/my-staff.css', 'body { color: red; }');

        $this->assertTrue($this->plugin->enable());

        $this->assertSame('body { color: red; }', file_get_contents($this->cssDir . '/my-staff.css'));
        $this->assertFileDoesNotExist($this->cssDir . '/custom-staff.css');
        $this->assertFileDoesNotExist($this->cssDir . '/custom-client.css');
    }

    #[Test]
    public function enableAddsTheDemoFilesNextToOtherFiles(): void
    {
        // Not a .css file yet, so the folder counts as empty
        mkdir($this->cssDir, 0755, true);
        file_put_contents($this->cssDir . '/notes.txt', 'mine');

        $this->plugin->enable();

        $this->assertSame('mine', file_get_contents($this->cssDir . '/notes.txt'));
        $this->assertFileExists($this->cssDir . '/custom-staff.css');
    }

    #[Test]
    public function enableStillCreatesTheInstanceWhenTheDirectoryCannotBeCreated(): void
    {
        // A file where the assets/ folder should be makes mkdir() fail
        file_put_contents($this->baseDir . '/assets', 'not a folder');

        $this->assertTrue($this->plugin->enable());

        $this->assertSame(1, $this->plugin->getNumInstances());
        $this->assertDirectoryDoesNotExist($this->cssDir);
        $this->assertStringContainsString(
            'Failed to create directory: ' . $this->cssDir,
            (string) @file_get_contents($this->errorLog)
        );
    }

    #[Test]
    public function enableLogsTheCreatedDirectoryAndDemoFiles(): void
    {
        $this->plugin->enable();

        $log = (string) @file_get_contents($this->errorLog);
        $this->assertStringContainsString('Created CSS directory: ' . $this->cssDir, $log);
        $this->assertStringContainsString('Copied demo file: custom-staff.css', $log);
        $this->assertStringContainsString('Copied demo file: custom-client.css', $log);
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
        // enable() runs only on install, so the folder must not depend on the instance
        $this->assertFileExists($this->cssDir . '/custom-staff.css');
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
}
