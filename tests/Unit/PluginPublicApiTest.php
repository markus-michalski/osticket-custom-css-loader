<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Unit;

use CustomCssLoader\Discovery\FilesystemCssDiscovery;
use CustomCssLoaderPlugin;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The plugin class offers only what osTicket calls, what its own file needs and
 * the seams the tests use. The work happens in the src/ classes.
 */
class PluginPublicApiTest extends TestCase
{
    #[Test]
    public function pluginClassHasNoPublicApiBeyondItsCallers(): void
    {
        $class = new ReflectionClass(CustomCssLoaderPlugin::class);

        $declared = array_values(array_map(
            static fn(ReflectionMethod $method): string => $method->getName(),
            array_filter(
                $class->getMethods(ReflectionMethod::IS_PUBLIC),
                static fn(ReflectionMethod $method): bool
                    => $method->getDeclaringClass()->getName() === CustomCssLoaderPlugin::class
            )
        ));
        sort($declared);

        $this->assertSame([
            'bootstrap',
            'clearStaticState',
            'enable',
            'getCssDirectoryPath',
            'injectPreparedCss',
            'isAutoloaderAvailable',
            'isMultiInstance',
            'resolveCssDirectoryPath',
            'setContextDetector',
            'setDiscoveryService',
        ], $declared);
    }

    #[Test]
    public function pluginClassHasNoPublicConstantsBesidesTheCssDirectory(): void
    {
        $constants = (new ReflectionClass(CustomCssLoaderPlugin::class))->getConstants();

        $this->assertSame(['CSS_DIR' => 'assets/custom/css'], $constants);
    }

    #[Test]
    public function anInjectedDiscoveryDecidesTheCssDirectory(): void
    {
        $plugin = new CustomCssLoaderPlugin();
        $plugin->setDiscoveryService(new FilesystemCssDiscovery('/srv/css'));

        $this->assertSame('/srv/css', $plugin->getCssDirectoryPath());
    }
}
