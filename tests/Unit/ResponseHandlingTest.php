<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Unit;

use CustomCssLoader\Discovery\FilesystemCssDiscovery;
use CustomCssLoader\Tests\Doubles\TestContextDetector;
use CustomCssLoaderPlugin;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Which responses the plugin buffers and changes
 */
class ResponseHandlingTest extends TestCase
{
    private const PAGE = '<html><head></head><body></body></html>';

    private string $cssDir;
    private CustomCssLoaderPlugin $plugin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cssDir = sys_get_temp_dir() . '/osticket-css-loader-response-' . uniqid();
        mkdir($this->cssDir, 0755, true);

        $this->plugin = new CustomCssLoaderPlugin();
        $this->plugin->setDiscoveryService(new FilesystemCssDiscovery($this->cssDir));
        $this->plugin->setContextDetector(new TestContextDetector('staff'));
        CustomCssLoaderPlugin::clearStaticState();
    }

    protected function tearDown(): void
    {
        CustomCssLoaderPlugin::clearStaticState();
        array_map('unlink', glob($this->cssDir . '/*') ?: []);
        rmdir($this->cssDir);

        parent::tearDown();
    }

    #[Test]
    public function bootstrapStartsOneBufferHoweverOftenItRuns(): void
    {
        file_put_contents($this->cssDir . '/my-staff.css', 'body {}');
        $level = ob_get_level();

        $this->plugin->bootstrap();
        $this->plugin->bootstrap();

        $this->assertSame($level + 1, ob_get_level());
    }

    #[Test]
    public function bootstrapStartsNoBufferWithoutStylesheets(): void
    {
        $level = ob_get_level();

        $this->plugin->bootstrap();

        $this->assertSame($level, ob_get_level());
    }

    #[Test]
    public function bootstrapStartsNoBufferWhenDisabled(): void
    {
        file_put_contents($this->cssDir . '/my-staff.css', 'body {}');
        $this->plugin->getConfig()?->set('enabled', false);
        $level = ob_get_level();

        $this->plugin->bootstrap();

        $this->assertSame($level, ob_get_level());
    }

    /**
     * @return array<string, array{string[], bool}> response headers, stylesheets added
     */
    public static function responses(): array
    {
        return [
            'no headers set' => [[], true],
            'HTML' => [['Content-Type: text/html; charset=UTF-8'], true],
            'HTML in other case' => [['content-type:  TEXT/HTML'], true],
            'HTML attachment' => [['Content-Type: text/html', 'Content-Disposition: attachment; filename="a.html"'], false],
            'HTML attachment in other case' => [['content-disposition: ATTACHMENT'], false],
            'HTML sent as a file, inline' => [['Content-Type: text/html', 'Content-Disposition: inline'], false],
            'file name only' => [['Content-Disposition: filename="a.html"'], false],
            'other header' => [['Cache-Control: no-cache'], true],
            'plain text' => [['Content-Type: text/plain'], false],
            'CSV' => [['Content-Type: text/csv'], false],
            'binary' => [['Content-Type: application/octet-stream'], false],
            'declared length' => [['Content-Type: text/html', 'Content-Length: 39'], false],
        ];
    }

    /**
     * @param string[] $headers
     */
    #[Test]
    #[DataProvider('responses')]
    public function stylesheetsAreOnlyAddedToHtmlPages(array $headers, bool $added): void
    {
        file_put_contents($this->cssDir . '/my-staff.css', 'body {}');
        $this->plugin->bootstrap();

        $result = CustomCssLoaderPlugin::injectPreparedCss(self::PAGE, $headers);

        if ($added) {
            $this->assertStringContainsString('my-staff.css', $result);
        } else {
            $this->assertSame(self::PAGE, $result);
        }
    }

    /**
     * @return array<string, array{string, bool}> response headers as PHP code, stylesheets added
     */
    public static function servedResponses(): array
    {
        return [
            'page' => ["header('Content-Type: text/html; charset=UTF-8');", true],
            'download' => [
                "header('Content-Type: text/html'); header('Content-Disposition: attachment; filename=\"a.html\"');",
                false,
            ],
        ];
    }

    #[Test]
    #[DataProvider('servedResponses')]
    public function theBufferReadsTheHeadersOfTheRunningResponse(string $headers, bool $added): void
    {
        // headers_list() is always empty on the command line, so ask a real web server
        file_put_contents($this->cssDir . '/my-staff.css', 'body {}');
        $root = dirname(__DIR__, 2);
        $router = $this->cssDir . '/router.php';
        file_put_contents($router, sprintf(
            "<?php\ndefine('INCLUDE_DIR', %s);\ndefine('ROOT_PATH', '/');\nrequire %s;\nrequire %s;\n"
            . "\$plugin = new CustomCssLoaderPlugin();\n"
            . "\$plugin->setDiscoveryService(new \\CustomCssLoader\\Discovery\\FilesystemCssDiscovery(%s));\n"
            . "\$_SERVER['SCRIPT_NAME'] = '/scp/index.php';\n\$plugin->bootstrap();\n%s\necho %s;\n",
            var_export($this->cssDir . '/', true),
            var_export($root . '/tests/Mocks/OsTicketMocks.php', true),
            var_export($root . '/class.CustomCssLoaderPlugin.php', true),
            var_export($this->cssDir, true),
            $headers,
            var_export(self::PAGE, true)
        ));

        $body = $this->serve($router);

        if ($added) {
            $this->assertStringContainsString('my-staff.css', $body);
        } else {
            $this->assertSame(self::PAGE, $body);
        }
    }

    private function serve(string $router): string
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($probe);
        $address = (string) stream_socket_get_name($probe, false);
        fclose($probe);

        $log = $this->cssDir . '/server.log';
        $output = ['file', $log, 'a'];
        $server = proc_open([PHP_BINARY, '-S', $address, $router], [1 => $output, 2 => $output], $pipes);
        self::assertNotFalse($server);

        try {
            for ($attempt = 0; $attempt < 100; $attempt++) {
                $body = @file_get_contents('http://' . $address . '/');
                if ($body !== false) {
                    return $body;
                }
                if (!proc_get_status($server)['running']) {
                    break;
                }
                usleep(50_000);
            }
            self::fail('The test server did not answer: ' . file_get_contents($log));
        } finally {
            proc_terminate($server);
            proc_close($server);
        }
    }
}
