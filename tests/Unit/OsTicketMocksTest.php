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
 * (include/class.plugin.php, include/class.config.php):
 *
 *   class.plugin.php:783  getConfig(?PluginInstance $instance = null, $defaults = [])
 *   class.config.php:68   get($key, $default=null)
 *
 * This pins the mocks only; it cannot notice a change in osTicket itself.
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
        // Untyped in osTicket: a typed override would be fatal there
        $this->assertFalse($parameters[1]->hasType());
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
