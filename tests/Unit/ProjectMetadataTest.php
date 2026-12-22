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

        foreach (['class.CustomCssLoaderPlugin.php', 'config.php'] as $file) {
            $this->assertStringContainsString('@license ' . self::LICENSE_ID, $this->read($file), $file);
        }
    }

    #[Test]
    public function readmeStaysMinimalAndPointsToTheWiki(): void
    {
        $readme = $this->read('README.md');

        $this->assertStringContainsString(self::WIKI_URL, $readme);
        $this->assertStringContainsString('## Installation', $readme);
        // Usage documentation lives in the wiki
        foreach (['## Usage', '## Configuration', '## How It Works', '## Development'] as $section) {
            $this->assertStringNotContainsString($section, $readme);
        }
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
        $this->assertStringNotContainsString('1.18.x', $this->read('class.CustomCssLoaderPlugin.php'));
    }

    #[Test]
    public function demoCssNamesNoCustomerBranding(): void
    {
        foreach (glob($this->root . '/assets/demo/*.css') ?: [] as $file) {
            $css = (string) file_get_contents($file);
            $this->assertDoesNotMatchRegularExpression('/MLM|Gallery|osticket-customizations/i', $css, $file);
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
    }

    private function read(string $path): string
    {
        $content = file_get_contents($this->root . '/' . $path);
        $this->assertIsString($content, $path);

        return $content;
    }
}
