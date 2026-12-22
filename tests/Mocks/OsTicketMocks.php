<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Mocks;

/**
 * Mock osTicket Classes for Testing
 *
 * These mocks allow testing the Custom CSS Loader plugin without requiring
 * a full osTicket installation.
 */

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
     */
    public function getConfig(): ?PluginConfig
    {
        return $this->config;
    }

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
     * @param array<string, string>|null $errors null lets addInstance() succeed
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
    public function addInstance(array $vars, array &$errors): bool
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
    public function upgrade(array &$errors = []): bool
    {
        return $this->pre_upgrade($errors) !== false;
    }

    /**
     * @param array<string, string> $errors
     */
    public function pre_upgrade(array &$errors): bool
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
 * Mock PluginConfig class
 */
class PluginConfig
{
    /** @var array<string, mixed> */
    private array $config = [
        'enabled' => true,
    ];

    /** @var array<string> keys written through set() */
    private array $writes = [];

    public function get(string $key): mixed
    {
        return $this->config[$key] ?? null;
    }

    public function set(string $key, mixed $value): void
    {
        $this->config[$key] = $value;
        $this->writes[] = $key;
    }

    /**
     * @return array<string>
     */
    public function getWrites(): array
    {
        return $this->writes;
    }

    public function getForm(): MockForm
    {
        return new MockForm();
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string> $errors
     * @return bool
     */
    public function pre_save(array &$config = [], array &$errors = []): bool
    {
        return true;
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
 * Mock Form class (for PluginConfig validation)
 */
class MockForm
{
    public function getField(string $name): MockFormField
    {
        return new MockFormField();
    }
}

/**
 * Mock FormField class
 */
class MockFormField
{
    public function addError(string $message): void
    {
        // No-op in mock
    }
}

/**
 * Mock BooleanField class
 *
 * @phpstan-type BooleanFieldConfig array{id?: string, label?: string, configuration?: array<string, mixed>, default?: bool}
 */
class BooleanField extends MockFormField
{
    /** @var BooleanFieldConfig */
    private array $config;

    /**
     * @param BooleanFieldConfig $config
     */
    public function __construct(array $config)
    {
        $this->config = $config;
    }
}

if (!class_exists('BooleanField', false)) {
    class_alias(BooleanField::class, 'BooleanField');
}

/**
 * Mock TextboxField class
 *
 * @phpstan-type TextboxFieldConfig array{id?: string, label?: string, configuration?: array<string, mixed>, default?: string}
 */
class TextboxField extends MockFormField
{
    /** @var TextboxFieldConfig */
    private array $config;

    /**
     * @param TextboxFieldConfig $config
     */
    public function __construct(array $config)
    {
        $this->config = $config;
    }
}

if (!class_exists('TextboxField', false)) {
    class_alias(TextboxField::class, 'TextboxField');
}

/**
 * Mock osTicket main class with header injection support
 */
class MockOsTicket
{
    /** @var array<string, string> */
    private array $headers = [];

    public function addExtraHeader(string $header, bool $pjax_script = false): void
    {
        $this->headers[md5($header)] = $header;
    }

    /**
     * @return array<string, string>
     */
    public function getExtraHeaders(): array
    {
        return $this->headers;
    }

    public function clearHeaders(): void
    {
        $this->headers = [];
    }
}

/**
 * Mock Signal system (osTicket's event system)
 */
class Signal
{
    /** @var array<string, array<callable>> */
    private static array $handlers = [];

    public static function connect(string $signal, callable $callback): void
    {
        if (!isset(self::$handlers[$signal])) {
            self::$handlers[$signal] = [];
        }
        self::$handlers[$signal][] = $callback;
    }

    public static function send(string $signal, mixed ...$args): void
    {
        if (!isset(self::$handlers[$signal])) {
            return;
        }

        foreach (self::$handlers[$signal] as $callback) {
            call_user_func_array($callback, $args);
        }
    }

    /**
     * @return array<callable>
     */
    public static function getHandlers(string $signal): array
    {
        return self::$handlers[$signal] ?? [];
    }

    public static function clearHandlers(?string $signal = null): void
    {
        if ($signal === null) {
            self::$handlers = [];
        } else {
            self::$handlers[$signal] = [];
        }
    }
}

// Make Signal available globally
if (!class_exists('Signal', false)) {
    class_alias(Signal::class, 'Signal');
}
