<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Unit;

use CustomCssLoader\Tests\Support\PluginProcess;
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
    use PluginProcess;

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
            $plugin->setContextDetector(new CustomCssLoader\Tests\Doubles\TestContextDetector('staff'));
            $plugin->bootstrap();
            echo json_encode([
                'directory' => $plugin->getCssDirectoryPath(),
                'page' => custom_css_loader_ob_callback('<html><head></head></html>'),
            ]);
            PHP);

        self::assertSame($this->rootDir . 'assets/custom/css', $result['directory']);
        self::assertIsString($result['page']);
        self::assertSame(1, substr_count($result['page'], '<link rel="stylesheet"'));
        self::assertStringContainsString('href="/support/assets/custom/css/my-staff.css?v=', $result['page']);
    }

    #[Test]
    public function withoutAnInjectedDetectorTheScriptNameDecidesTheContext(): void
    {
        mkdir($this->rootDir . 'assets/custom/css', 0755, true);
        file_put_contents($this->rootDir . 'assets/custom/css/my-staff.css', 'body {}');

        $result = $this->runPlugin(true, <<<'PHP'
            $_SERVER['SCRIPT_NAME'] = '/support/scp/index.php';
            $plugin->bootstrap();
            echo json_encode(['page' => custom_css_loader_ob_callback('<html><head></head></html>')]);
            PHP);

        self::assertIsString($result['page']);
        self::assertStringContainsString('my-staff.css', $result['page']);
    }

    #[Test]
    public function aRootDirThatIsNoStringIsIgnored(): void
    {
        $result = $this->runPlugin(true, <<<'PHP'
            echo json_encode(['directory' => $plugin->getCssDirectoryPath()]);
            PHP, 'true');

        self::assertSame($this->baseDir . '/private/assets/custom/css', $result['directory']);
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

    #[Test]
    public function theContextIsReadBelowRootPath(): void
    {
        mkdir($this->rootDir . 'assets/custom/css', 0755, true);
        file_put_contents($this->rootDir . 'assets/custom/css/my-client.css', 'body {}');
        file_put_contents($this->rootDir . 'assets/custom/css/my-staff.css', 'body {}');

        $result = $this->runPlugin(true, <<<'PHP'
            $_SERVER['SCRIPT_NAME'] = '/scp/desk/open.php';
            $plugin->bootstrap();
            echo json_encode(['page' => custom_css_loader_ob_callback('<html><head></head></html>')]);
            PHP, null, '/scp/desk/');

        self::assertIsString($result['page']);
        self::assertStringContainsString('my-client.css', $result['page']);
        self::assertStringNotContainsString('my-staff.css', $result['page']);
    }

    /**
     * Run the body in a fresh process with $plugin created, and decode its JSON output.
     *
     * @return array<string, mixed>
     */
    private function runPlugin(
        bool $defineRootDir,
        string $body,
        ?string $rootDirLiteral = null,
        string $rootPath = '/support/'
    ): array {
        $root = dirname(__DIR__, 2);
        $script = $this->baseDir . '/run.php';
        $errorFile = $this->baseDir . '/stderr.txt';

        file_put_contents($script, sprintf(
            "<?php\nini_set('log_errors', '1');\nini_set('error_log', %s);\n"
            . "define('INCLUDE_DIR', %s);\ndefine('ROOT_PATH', %s);\n%s"
            . "require %s;\nrequire %s;\n\$plugin = new CustomCssLoaderPlugin();\nob_start();\n%s\n"
            . "\$out = ob_get_clean();\nfwrite(STDERR, \$out);\n",
            var_export($this->baseDir . '/error.log', true),
            var_export($this->includeDir, true),
            var_export($rootPath, true),
            $defineRootDir
                ? sprintf("define('ROOT_DIR', %s);\n", $rootDirLiteral ?? var_export($this->rootDir, true))
                : '',
            var_export($root . '/tests/Mocks/OsTicketMocks.php', true),
            var_export($root . '/class.CustomCssLoaderPlugin.php', true),
            $body
        ));

        // The result goes to stderr: stdout passes through the plugin's output buffer
        $result = $this->runPhpScript($script, $errorFile);
        $output = $result['stderr'];

        self::assertSame(0, $result['exit'], $output);
        $decoded = json_decode($output, true);
        self::assertIsArray($decoded, $output);

        // A JSON object decodes to string keys; say so instead of asserting it in a doc comment
        return array_combine(array_map(strval(...), array_keys($decoded)), $decoded);
    }
}
