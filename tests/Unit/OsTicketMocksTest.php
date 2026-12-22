<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Unit;

use CustomCssLoader\Tests\Mocks\Plugin;
use CustomCssLoader\Tests\Mocks\PluginConfig;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The mocks follow the osTicket 1.17.9 / 1.18.5 signatures the plugin relies on
 * (include/class.plugin.php, include/class.config.php).
 */
class OsTicketMocksTest extends TestCase
{
    #[Test]
    public function getConfigTakesAnInstanceAndDefaultsLikeOsTicket(): void
    {
        $parameters = (new ReflectionMethod(Plugin::class, 'getConfig'))->getParameters();

        $this->assertSame(['instance', 'defaults'], array_map(
            static fn(\ReflectionParameter $parameter): string => $parameter->getName(),
            $parameters
        ));
        $this->assertSame('?PluginInstance', (string) $parameters[0]->getType());
        $this->assertNull($parameters[0]->getDefaultValue());
        $this->assertSame([], $parameters[1]->getDefaultValue());
    }

    #[Test]
    public function configGetReturnsTheGivenDefaultForUnsetKeys(): void
    {
        $config = new PluginConfig();

        $this->assertSame('fallback', $config->get('missing', 'fallback'));
        $this->assertNull($config->get('missing'));
    }
}
