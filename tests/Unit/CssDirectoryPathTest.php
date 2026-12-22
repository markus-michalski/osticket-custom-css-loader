<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Unit;

use CustomCssLoaderPlugin;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The CSS directory must be the folder the generated links point to:
 * <osTicket root>/assets/custom/css, wherever include/ lives.
 */
class CssDirectoryPathTest extends TestCase
{
    private const WEB_ROOT = '/var/www/osticket/';

    #[Test]
    public function includeInsideTheWebRootResolvesBelowTheRoot(): void
    {
        $path = CustomCssLoaderPlugin::resolveCssDirectoryPath(self::WEB_ROOT, '/var/www/osticket/include/');

        $this->assertSame('/var/www/osticket/assets/custom/css', $path);
    }

    #[Test]
    public function includeOutsideTheWebRootStillResolvesBelowTheRoot(): void
    {
        $path = CustomCssLoaderPlugin::resolveCssDirectoryPath(self::WEB_ROOT, '/srv/osticket-include/');

        $this->assertSame('/var/www/osticket/assets/custom/css', $path);
    }

    #[Test]
    public function directoryAndUrlPointToTheSameFolderForBothLayouts(): void
    {
        // ROOT_PATH is '/' in the tests, so the URL path is relative to the web root
        $urlPath = (new CustomCssLoaderPlugin())->getCssDirectoryUrl();
        $expected = rtrim(self::WEB_ROOT, '/') . $urlPath;

        foreach (['/var/www/osticket/include/', '/srv/osticket-include/'] as $includeDir) {
            $this->assertSame(
                $expected,
                CustomCssLoaderPlugin::resolveCssDirectoryPath(self::WEB_ROOT, $includeDir),
                'include/ at ' . $includeDir
            );
        }
    }

    #[Test]
    public function rootWithoutTrailingSlashIsAccepted(): void
    {
        $this->assertSame(
            '/var/www/osticket/assets/custom/css',
            CustomCssLoaderPlugin::resolveCssDirectoryPath('/var/www/osticket', null)
        );
    }

    #[Test]
    public function withoutRootDirTheParentOfIncludeIsUsed(): void
    {
        $this->assertSame(
            '/var/www/osticket/assets/custom/css',
            CustomCssLoaderPlugin::resolveCssDirectoryPath(null, '/var/www/osticket/include/')
        );
    }

    #[Test]
    public function emptyRootDirFallsBackToIncludeDir(): void
    {
        $this->assertSame(
            '/var/www/osticket/assets/custom/css',
            CustomCssLoaderPlugin::resolveCssDirectoryPath('', '/var/www/osticket/include/')
        );
    }

    #[Test]
    public function withoutAnyConstantThePathIsEmpty(): void
    {
        $this->assertSame('', CustomCssLoaderPlugin::resolveCssDirectoryPath(null, null));
    }
}
