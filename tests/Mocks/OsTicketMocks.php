<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Mocks;

/**
 * Mock osTicket Classes for Testing
 *
 * These mocks allow testing the Custom CSS Loader plugin without requiring
 * a full osTicket installation. Signatures follow osTicket 1.17.9 / 1.18.5
 * (include/class.plugin.php, include/class.config.php, include/class.forms.php).
 */

/**
 * Mock PluginInstance (osTicket: a database model of one configured instance)
 */
class PluginInstance
{
}

if (!class_exists('PluginInstance', false)) {
    class_alias(PluginInstance::class, 'PluginInstance');
}

/**
 * Mock Plugin base class
 *
 * Follows osTicket 1.17/1.18 (include/class.plugin.php): enable() is called once on
 * install and its return value is ignored, upgrade() calls pre_upgrade() whenever
 * the plugin is loaded, isMultiInstance() decides whether more instances are allowed.
 */
class Plugin
{
    protected ?PluginConfig $config;

    /** @var array<array<string, mixed>> */
    protected array $instances = [];

    /** @var array<string, string>|null errors addInstance() reports, null = it succeeds */
    private ?array $addInstanceErrors = null;

    public function __construct()
    {
        $this->config = new PluginConfig();
    }

    /**
     * osTicket returns null when the plugin has no config class.
     *
     * @param array<string, mixed> $defaults
     */
    public function getConfig(?\PluginInstance $instance = null, $defaults = []): ?PluginConfig
    {
        return $this->config;
    }

    /**
     * Test helper: replace the config object, null = plugin without config.
     */
    public function setConfig(?PluginConfig $config): void
    {
        $this->config = $config;
    }

    public function getName(): string
    {
        return 'Custom CSS Loader';
    }

    public function isMultiInstance(): bool
    {
        return true;
    }

    public function getNumInstances(): int
    {
        return count($this->instances);
    }

    /**
     * Test helper: let addInstance() fail with these errors, null = it succeeds.
     *
     * @param array<string, string>|null $errors
     */
    public function failAddInstance(?array $errors): void
    {
        $this->addInstanceErrors = $errors;
    }

    /**
     * @param array<string, mixed> $vars
     * @param array<string, string> $errors
     * @return bool osTicket returns the instance or false
     */
    public function addInstance($vars, &$errors): bool
    {
        if ($this->addInstanceErrors !== null) {
            $errors = $this->addInstanceErrors;
            return false;
        }

        $this->instances[] = $vars;
        return true;
    }

    public function bootstrap(): void
    {
        // Override in child classes
    }

    /**
     * @param array<string, string> $errors
     */
    public function upgrade(&$errors = []): bool
    {
        return $this->pre_upgrade($errors) !== false;
    }

    /**
     * @param array<string, string> $errors
     */
    public function pre_upgrade(&$errors): bool
    {
        return true;
    }

    public function enable(): bool
    {
        return true;
    }
}

// Make Plugin available globally for class.CustomCssLoaderPlugin.php
if (!class_exists('Plugin', false)) {
    class_alias(Plugin::class, 'Plugin');
}

/**
 * Mock PluginConfig class (osTicket: Config backed by the config table)
 */
class PluginConfig
{
    /** @var array<string, mixed> */
    private array $config = [
        'enabled' => true,
    ];

    /** @var array<string> keys written through set() */
    private array $writes = [];

    /** Namespace the settings are stored under, null for a new instance */
    public mixed $namespace;

    /**
     * @param array<string, mixed> $defaults
     */
    public function __construct(mixed $namespace = null, array $defaults = [])
    {
        $this->namespace = $namespace;
        $this->config = $defaults + $this->config;
    }

    /**
     * @param string $key
     * @param mixed $default
     */
    public function get($key, $default = null): mixed
    {
        return $this->config[$key] ?? $default;
    }

    /**
     * @param string $key
     * @param mixed $value
     */
    public function set($key, $value): void
    {
        $this->config[$key] = $value;
        $this->writes[] = $key;
    }

    /**
     * Test helper: keys written through set().
     *
     * @return array<string>
     */
    public function getWrites(): array
    {
        return $this->writes;
    }

    /**
     * @return array<string, object>
     */
    public function getOptions(): array
    {
        return [];
    }
}

// Make PluginConfig available globally
if (!class_exists('PluginConfig', false)) {
    class_alias(PluginConfig::class, 'PluginConfig');
}

/**
 * Mock FormField: keeps the options it was created with, like osTicket's $ht.
 */
class FormField
{
    /** @var array<string, mixed> */
    private array $ht;

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(array $options = [])
    {
        $this->ht = $options;
    }

    public function get(string $what, mixed $default = null): mixed
    {
        return $this->ht[$what] ?? $default;
    }
}

/**
 * Mock BooleanField class (checkbox)
 */
class BooleanField extends FormField
{
}

if (!class_exists('BooleanField', false)) {
    class_alias(BooleanField::class, 'BooleanField');
}
