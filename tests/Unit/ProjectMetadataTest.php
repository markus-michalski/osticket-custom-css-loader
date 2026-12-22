<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * README, license and analysis setup say what the plugin really does and is.
 */
class ProjectMetadataTest extends TestCase
{
    private const LICENSE_ID = 'GPL-2.0-or-later';
    private const WIKI_URL = 'https://faq.markus-michalski.net/en/osticket/custom-css-loader';

    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    #[Test]
    public function licenseFileHoldsTheFullGplV2Text(): void
    {
        $license = $this->read('LICENSE');

        $this->assertStringContainsString('GNU GENERAL PUBLIC LICENSE', $license);
        $this->assertStringContainsString('Version 2, June 1991', $license);
        $this->assertStringContainsString('TERMS AND CONDITIONS FOR COPYING, DISTRIBUTION AND MODIFICATION', $license);
        $this->assertStringContainsString('END OF TERMS AND CONDITIONS', $license);
        $this->assertStringContainsString('NO WARRANTY', $license);
    }

    #[Test]
    public function everyFileNamesTheSameLicense(): void
    {
        /** @var array{license: string} $composer */
        $composer = json_decode($this->read('composer.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(self::LICENSE_ID, $composer['license']);

        $this->assertStringContainsString(self::LICENSE_ID, $this->read('README.md'));
        $this->assertDoesNotMatchRegularExpression('/GPL-2\.0(?!-or-later)/', $this->read('README.md'));

        $files = ['class.CustomCssLoaderPlugin.php', 'config.php'];
        $sources = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root . '/src', \FilesystemIterator::SKIP_DOTS)
        );
        /** @var \SplFileInfo $source */
        foreach ($sources as $source) {
            $files[] = substr($source->getPathname(), strlen($this->root) + 1);
        }

        foreach ($files as $file) {
            preg_match_all('/@license\s+(\S+)/', $this->read($file), $matches);
            $this->assertSame([self::LICENSE_ID], $matches[1], $file);
        }
    }

    #[Test]
    public function readmeStaysMinimalAndPointsToTheWiki(): void
    {
        $readme = $this->read('README.md');

        $this->assertStringContainsString(self::WIKI_URL, $readme);
        // Usage documentation lives in the wiki: no further sections
        preg_match_all('/^#{2,} (.+)$/m', $readme, $headings);
        $this->assertSame(['Requirements', 'Installation', 'License', 'Support Development'], $headings[1]);
        // The release ZIP already holds the custom-css-loader/ folder
        $this->assertStringContainsString('into `include/plugins/`', $readme);
        $this->assertStringNotContainsString('to `include/plugins/custom-css-loader', $readme);
        // The plugin injects through an output buffer callback, not osTicket's extra headers
        $this->assertStringNotContainsString('addExtraHeader', $readme);
    }

    #[Test]
    public function readmeNamesTheSupportedVersionsOfPluginPhp(): void
    {
        /** @var array{requires: array{php: string, osticket: string}} $manifest */
        $manifest = require $this->root . '/plugin.php';
        $readme = $this->read('README.md');

        $this->assertStringContainsString('osTicket ' . $manifest['requires']['osticket'], $readme);
        $this->assertStringContainsString('PHP ' . $manifest['requires']['php'], $readme);
        $this->assertStringContainsString(
            'Plugin for osTicket ' . $manifest['requires']['osticket'] . ' and newer',
            $this->read('class.CustomCssLoaderPlugin.php')
        );
    }

    #[Test]
    public function demoCssNamesNoCustomerBranding(): void
    {
        $files = glob($this->root . '/assets/demo/*.css') ?: [];
        $this->assertNotEmpty($files);

        // CHANGELOG.md ships in the release ZIP, too
        foreach ([...$files, $this->root . '/CHANGELOG.md'] as $file) {
            $content = (string) file_get_contents($file);
            $this->assertDoesNotMatchRegularExpression('/MLM|osticket-customizations/i', $content, $file);
        }
    }

    #[Test]
    public function demoHeaderTextIsNotPaintedInTheHeaderBackgroundColor(): void
    {
        preg_match_all('/([^{}]*#header[^{}]*)\{([^}]*)\}/', $this->read('assets/demo/wide-layout-staff.css'), $rules);
        $this->assertNotEmpty($rules[2]);

        foreach ($rules[2] as $i => $body) {
            $this->assertDoesNotMatchRegularExpression(
                '/(?<![-\w])color:\s*var\(--wide-layout-accent\)/',
                $body,
                trim($rules[1][$i])
            );
        }
    }

    #[Test]
    public function localAndCiStaticAnalysisUseTheSameSettings(): void
    {
        /** @var array{scripts: array<string, string>} $composer */
        $composer = json_decode($this->read('composer.json'), true, 512, JSON_THROW_ON_ERROR);
        // No paths or level on the command line: phpstan.neon alone decides
        $this->assertSame('phpstan analyse', $composer['scripts']['analyse']);

        $workflow = $this->read('.github/workflows/ci.yml');
        $this->assertStringContainsString('run: composer analyse', $workflow);
        $this->assertStringNotContainsString('vendor/bin/phpstan', $workflow);

        $config = $this->read('phpstan.neon');
        $this->assertMatchesRegularExpression('/^\s+- tests$/m', $config);
        $this->assertMatchesRegularExpression('/^\s+level: max$/m', $config);
        // Only the PHP 8.0 smoke script is left out
        $this->assertSame(1, preg_match('/excludePaths:\n((?:\s+(?:#|-).*\n)+)/', $config, $excluded));
        preg_match_all('/^\s+- (\S+)$/m', $excluded[1] ?? '', $paths);
        $this->assertSame(['tests/unsupported-php-smoke.php'], $paths[1]);
    }

    private function read(string $path): string
    {
        $content = file_get_contents($this->root . '/' . $path);
        $this->assertIsString($content, $path);

        return $content;
    }
}
