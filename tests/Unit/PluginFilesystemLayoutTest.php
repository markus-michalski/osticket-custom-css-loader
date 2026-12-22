<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The plugin against an osTicket-like directory layout with the real constants.
 *
 * ROOT_DIR, INCLUDE_DIR and ROOT_PATH cannot be redefined, so every case runs
 * in its own PHP process. include/ lives outside the web root here, and the
 * plugin's plugin.php is in place below it, as in a real installation.
 */
class PluginFilesystemLayoutTest extends TestCase
{
    private string $baseDir;
    private string $rootDir;
    private string $includeDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->baseDir = sys_get_temp_dir() . '/osticket-css-loader-layout-' . uniqid();
        $this->rootDir = $this->baseDir . '/webroot/';
        $this->includeDir = $this->baseDir . '/private/include/';

        // The plugin directory below INCLUDE_DIR is named like this checkout
        $pluginDir = $this->includeDir . 'plugins/' . basename(dirname(__DIR__, 2));
        mkdir($this->rootDir, 0755, true);
        mkdir($pluginDir, 0755, true);
        copy(dirname(__DIR__, 2) . '/plugin.php', $pluginDir . '/plugin.php');
    }

    protected function tearDown(): void
    {
        $this->remove($this->baseDir);

        parent::tearDown();
    }

    #[Test]
    public function filesAreReadFromTheRootDirAndLinkedBelowTheRootPath(): void
    {
        mkdir($this->rootDir . 'assets/custom/css', 0755, true);
        file_put_contents($this->rootDir . 'assets/custom/css/my-staff.css', 'body {}');

        $result = $this->runPlugin(true, <<<'PHP'
            $plugin->setTestContext('staff');
            $plugin->bootstrap();
            echo json_encode([
                'directory' => $plugin->getCssDirectoryPath(),
                'links' => CustomCssLoaderPlugin::getCssLinkTags(),
            ]);
            PHP);

        self::assertSame($this->rootDir . 'assets/custom/css', $result['directory']);
        self::assertCount(1, $result['links']);
        self::assertStringContainsString('href="/support/assets/custom/css/my-staff.css?v=', $result['links'][0]);
    }

    #[Test]
    public function withoutRootDirTheDirectoryIsNextToInclude(): void
    {
        $result = $this->runPlugin(false, <<<'PHP'
            echo json_encode(['directory' => $plugin->getCssDirectoryPath()]);
            PHP);

        self::assertSame($this->baseDir . '/private/assets/custom/css', $result['directory']);
    }

    #[Test]
    public function bootstrapCreatesAndWritesNothing(): void
    {
        $result = $this->runPlugin(true, <<<'PHP'
            $plugin->bootstrap();
            echo json_encode(['writes' => $plugin->getConfig()->getWrites()]);
            PHP);

        self::assertSame([], $result['writes']);
        self::assertDirectoryDoesNotExist($this->rootDir . 'assets');
        self::assertDirectoryDoesNotExist($this->baseDir . '/private/assets');
    }

    #[Test]
    public function aStaleVersionValueDoesNotTriggerAnyUpdate(): void
    {
        // What saving the old form left behind: the disabled field stored as empty
        $result = $this->runPlugin(true, <<<'PHP'
            $plugin->getConfig()->set('installed_version', '');
            $plugin->bootstrap();
            $errors = [];
            $plugin->upgrade($errors);
            echo json_encode(['writes' => $plugin->getConfig()->getWrites()]);
            PHP);

        self::assertSame(['installed_version'], $result['writes']);
        self::assertDirectoryDoesNotExist($this->rootDir . 'assets');
    }

    #[Test]
    public function enableCreatesTheDirectoryBelowTheRootDirAndWritesNoConfig(): void
    {
        $result = $this->runPlugin(true, <<<'PHP'
            $enabled = $plugin->enable();
            echo json_encode(['enabled' => $enabled, 'writes' => $plugin->getConfig()->getWrites()]);
            PHP);

        self::assertTrue($result['enabled']);
        self::assertSame([], $result['writes']);
        self::assertFileExists($this->rootDir . 'assets/custom/css/custom-staff.css');
        self::assertDirectoryDoesNotExist($this->baseDir . '/private/assets');
    }

    /**
     * Run the body in a fresh process with $plugin created, and decode its JSON output.
     *
     * @return array<string, mixed>
     */
    private function runPlugin(bool $defineRootDir, string $body): array
    {
        $root = dirname(__DIR__, 2);
        $script = $this->baseDir . '/run.php';
        $errorFile = $this->baseDir . '/stderr.txt';

        file_put_contents($script, sprintf(
            "<?php\nini_set('log_errors', '1');\nini_set('error_log', %s);\n"
            . "define('INCLUDE_DIR', %s);\ndefine('ROOT_PATH', '/support/');\n%s"
            . "require %s;\nrequire %s;\n\$plugin = new CustomCssLoaderPlugin();\nob_start();\n%s\n"
            . "\$out = ob_get_clean();\nfwrite(STDERR, \$out);\n",
            var_export($this->baseDir . '/error.log', true),
            var_export($this->includeDir, true),
            $defineRootDir ? sprintf("define('ROOT_DIR', %s);\n", var_export($this->rootDir, true)) : '',
            var_export($root . '/tests/Mocks/OsTicketMocks.php', true),
            var_export($root . '/class.CustomCssLoaderPlugin.php', true),
            $body
        ));

        // The result goes to stderr: stdout passes through the plugin's output buffer
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=stderr', $script],
            [1 => ['pipe', 'w'], 2 => ['file', $errorFile, 'w']],
            $pipes
        );
        self::assertIsResource($process);

        stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $exit = proc_close($process);
        $output = (string) file_get_contents($errorFile);

        self::assertSame(0, $exit, $output);
        $decoded = json_decode($output, true);
        self::assertIsArray($decoded, $output);

        return $decoded;
    }

    private function remove(string $path): void
    {
        if (is_dir($path)) {
            foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
                $this->remove($path . '/' . $entry);
            }
            rmdir($path);

            return;
        }

        if (is_file($path)) {
            unlink($path);
        }
    }
}
