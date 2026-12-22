<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The plugin file must load without a fatal error when vendor/ is missing,
 * for example after a plain git clone without composer install.
 *
 * The check happens when the file is included, so each case runs in a
 * separate PHP process with a copy of the plugin that has no vendor/ directory.
 */
class AutoloaderGuardTest extends TestCase
{
    private const PLUGIN_FILES = ['class.CustomCssLoaderPlugin.php', 'config.php', 'plugin.php'];

    private string $pluginDir;
    private string $errorLog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pluginDir = sys_get_temp_dir() . '/osticket-css-loader-novendor-' . uniqid();
        mkdir($this->pluginDir, 0755, true);

        $root = dirname(__DIR__, 2);
        foreach (self::PLUGIN_FILES as $file) {
            copy($root . '/' . $file, $this->pluginDir . '/' . $file);
        }

        $this->errorLog = $this->pluginDir . '/error.log';
    }

    protected function tearDown(): void
    {
        foreach (glob($this->pluginDir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->pluginDir);

        parent::tearDown();
    }

    #[Test]
    public function pluginLoadsAndStaysInactiveWithoutVendorDirectory(): void
    {
        $result = $this->runScript(<<<'PHP'
            $plugin = new CustomCssLoaderPlugin();
            $plugin->bootstrap();
            echo '<html><head><title>t</title></head><body>ok</body></html>';
            PHP);

        self::assertSame(0, $result['exit'], 'Plugin aborted the request: ' . $result['stderr'] . $result['log']);
        self::assertSame('<html><head><title>t</title></head><body>ok</body></html>', $result['stdout']);
    }

    #[Test]
    public function missingAutoloaderIsLoggedExactlyOnce(): void
    {
        $result = $this->runScript(<<<'PHP'
            $plugin = new CustomCssLoaderPlugin();
            $plugin->bootstrap();
            $plugin->bootstrap();
            PHP);

        self::assertSame(0, $result['exit'], $result['stderr'] . $result['log']);
        self::assertSame(1, substr_count($result['log'], 'vendor/autoload.php'), 'Log: ' . $result['log']);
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

    /**
     * @return array{exit: int, stdout: string, stderr: string, log: string}
     */
    private function runScript(string $body): array
    {
        $mocks = dirname(__DIR__) . '/Mocks/OsTicketMocks.php';
        $script = $this->pluginDir . '/run.php';

        file_put_contents($script, sprintf(
            "<?php\nini_set('log_errors', '1');\nini_set('error_log', %s);\nrequire %s;\nrequire %s;\n%s\n",
            var_export($this->errorLog, true),
            var_export($mocks, true),
            var_export($this->pluginDir . '/class.CustomCssLoaderPlugin.php', true),
            $body
        ));

        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=stderr', $script],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        self::assertIsResource($process);

        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        return [
            'exit' => $exit,
            'stdout' => $stdout,
            'stderr' => $stderr,
            'log' => is_file($this->errorLog) ? (string) file_get_contents($this->errorLog) : '',
        ];
    }
}
