<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The plugin file must load without a fatal error when vendor/ is missing or
 * broken, and work as before when it is complete.
 *
 * The check happens when the file is included, so each case runs a copy of the
 * plugin in a separate PHP process.
 */
class AutoloaderGuardTest extends TestCase
{
    private const PLUGIN_FILES = ['class.CustomCssLoaderPlugin.php', 'config.php', 'plugin.php'];

    private const PAGE = '<html><head><title>t</title></head><body>ok</body></html>';

    private string $pluginDir;
    private string $errorLog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pluginDir = sys_get_temp_dir() . '/osticket-css-loader-guard-' . uniqid();
        mkdir($this->pluginDir, 0755, true);

        $root = dirname(__DIR__, 2);
        foreach (self::PLUGIN_FILES as $file) {
            copy($root . '/' . $file, $this->pluginDir . '/' . $file);
        }

        $this->errorLog = $this->pluginDir . '/error.log';
    }

    protected function tearDown(): void
    {
        $this->remove($this->pluginDir);

        parent::tearDown();
    }

    /**
     * @return array<string, array{string|null}> content of vendor/autoload.php, null = no vendor/
     */
    public static function brokenAutoloaders(): array
    {
        $real = var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true);

        return [
            'no vendor directory' => [null],
            'autoloader without the src/ classes' => ['<?php // no class map'],
            'autoloader requires a missing file' => ["<?php require __DIR__ . '/composer/missing.php';"],
            'autoloader throws an exception' => ["<?php throw new \\RuntimeException('platform');"],
            // Composer registers its class loader before it loads the "files" entries
            'loader registered, then a package file is missing'
                => ["<?php require {$real}; require __DIR__ . '/missing-package/file.php';"],
        ];
    }

    #[Test]
    #[DataProvider('brokenAutoloaders')]
    public function pluginStaysInactiveWithoutUsableAutoloader(?string $autoloader): void
    {
        $this->writeAutoloader($autoloader);

        $result = $this->runScript(sprintf(<<<'PHP'
            $plugin = new CustomCssLoaderPlugin();
            $plugin->bootstrap();
            fwrite(STDERR, json_encode([
                'started' => defined('CUSTOM_CSS_LOADER_OB_STARTED'),
                'addedBuffers' => ob_get_level() - $baseLevel,
                'available' => CustomCssLoaderPlugin::isAutoloaderAvailable(),
            ]));
            echo %s;
            PHP, var_export(self::PAGE, true)));

        self::assertSame(0, $result['exit'], 'Plugin aborted the request: ' . $result['stderr'] . $result['log']);
        self::assertSame(self::PAGE, $result['stdout']);
        self::assertSame('{"started":false,"addedBuffers":0,"available":false}', $result['stderr']);
    }

    #[Test]
    #[DataProvider('brokenAutoloaders')]
    public function unusableAutoloaderIsLoggedOncePerRequest(?string $autoloader): void
    {
        $this->writeAutoloader($autoloader);

        $result = $this->runScript(<<<'PHP'
            $plugin = new CustomCssLoaderPlugin();
            $plugin->bootstrap();
            $plugin->bootstrap();
            PHP);

        self::assertSame(0, $result['exit'], $result['stderr'] . $result['log']);
        self::assertSame(1, substr_count($result['log'], '[Custom CSS Loader]'), 'Log: ' . $result['log']);
        self::assertStringContainsString('composer install', $result['log']);
    }

    #[Test]
    public function enableStillWorksWithoutVendorDirectory(): void
    {
        $result = $this->runScript(<<<'PHP'
            $plugin = new CustomCssLoaderPlugin();
            echo var_export($plugin->enable(), true);
            PHP);

        self::assertSame(0, $result['exit'], $result['stderr'] . $result['log']);
        self::assertSame('true', $result['stdout']);
    }

    #[Test]
    public function cssIsInjectedWhenTheAutoloaderIsPresent(): void
    {
        $root = dirname(__DIR__, 2);
        symlink($root . '/vendor', $this->pluginDir . '/vendor');
        mkdir($this->pluginDir . '/css');
        file_put_contents($this->pluginDir . '/css/my-staff.css', 'body {}');

        $result = $this->runScript(sprintf(<<<'PHP'
            $plugin = new CustomCssLoaderPlugin();
            $plugin->setTestCssDirectory(%s);
            $plugin->setTestContext('staff');
            $plugin->bootstrap();
            echo %s;
            PHP, var_export($this->pluginDir . '/css', true), var_export(self::PAGE, true)));

        self::assertSame(0, $result['exit'], $result['stderr'] . $result['log']);
        self::assertStringContainsString('my-staff.css?v=', $result['stdout']);
        self::assertStringNotContainsString('[Custom CSS Loader]', $result['log']);
    }

    private function writeAutoloader(?string $content): void
    {
        if ($content === null) {
            return;
        }

        mkdir($this->pluginDir . '/vendor');
        file_put_contents($this->pluginDir . '/vendor/autoload.php', $content);
    }

    private function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
                $this->remove($path . '/' . $entry);
            }
            rmdir($path);

            return;
        }

        unlink($path);
    }

    /**
     * @return array{exit: int, stdout: string, stderr: string, log: string}
     */
    private function runScript(string $body): array
    {
        $mocks = dirname(__DIR__) . '/Mocks/OsTicketMocks.php';
        $script = $this->pluginDir . '/run.php';
        $errorFile = $this->pluginDir . '/stderr.txt';

        file_put_contents($script, sprintf(
            "<?php\nini_set('log_errors', '1');\nini_set('error_log', %s);\nrequire %s;\n"
            . "\$baseLevel = ob_get_level();\nrequire %s;\n%s\n",
            var_export($this->errorLog, true),
            var_export($mocks, true),
            var_export($this->pluginDir . '/class.CustomCssLoaderPlugin.php', true),
            $body
        ));

        // stderr goes to a file so that a chatty child cannot block on a full pipe
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=stderr', $script],
            [1 => ['pipe', 'w'], 2 => ['file', $errorFile, 'w']],
            $pipes
        );
        self::assertIsResource($process);

        $stdout = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $exit = proc_close($process);

        return [
            'exit' => $exit,
            'stdout' => $stdout,
            'stderr' => (string) file_get_contents($errorFile),
            'log' => is_file($this->errorLog) ? (string) file_get_contents($this->errorLog) : '',
        ];
    }
}
