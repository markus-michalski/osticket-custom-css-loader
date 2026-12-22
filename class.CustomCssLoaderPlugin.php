<?php

declare(strict_types=1);

/**
 * Custom CSS Loader Plugin for osTicket 1.17 and newer (see plugin.php)
 *
 * Automatically loads custom CSS files from assets/custom/css/
 * based on filename patterns (staff/client) for Admin Panel and Client Portal.
 *
 * @author Markus Michalski
 * @license GPL-2.0-or-later
 */

// PSR-4 autoloader for the src/ classes (via Composer). Without a usable one the
// plugin stays inactive instead of ending every osTicket request in a fatal error.
$customCssLoaderAutoload = __DIR__ . '/vendor/autoload.php';
$customCssLoaderProblem = null;
$customCssLoaderHint = 'Install a release ZIP or run "composer install --no-dev" in the plugin directory.';

// PHPStan assumes PHP 8.1+ from composer.json; this guard is for osTicket installs on PHP 8.0
if (PHP_VERSION_ID < 80100) { // @phpstan-ignore smaller.alwaysFalse
    // Checked first: src/ needs PHP 8.1 syntax, and this names the cause in the log
    $customCssLoaderProblem = 'PHP ' . PHP_VERSION . ' is too old, the plugin needs PHP 8.1 or newer';
    $customCssLoaderHint = 'Update PHP to use the plugin.';
} elseif (!is_file($customCssLoaderAutoload)) {
    $customCssLoaderProblem = $customCssLoaderAutoload . ' is missing';
} else {
    try {
        // @: a file missing behind the autoloader raises a warning before the Error
        @require_once $customCssLoaderAutoload;
        if (!@class_exists(\CustomCssLoader\CssLoaderOrchestrator::class)) {
            $customCssLoaderProblem = $customCssLoaderAutoload . ' does not load the plugin classes';
        }
    } catch (\Throwable $e) {
        $customCssLoaderProblem = $customCssLoaderAutoload . ' cannot be loaded (' . $e->getMessage() . ')';
    }
}

if ($customCssLoaderProblem !== null) {
    // Composer may have registered its class loader before failing, so remember the failure
    defined('CUSTOM_CSS_LOADER_UNAVAILABLE') || define('CUSTOM_CSS_LOADER_UNAVAILABLE', true);
    error_log(sprintf(
        '[Custom CSS Loader] %s, the plugin stays inactive. %s',
        $customCssLoaderProblem,
        $customCssLoaderHint
    ));
}

// Only include osTicket classes if they exist (not in test environment)
if (defined('INCLUDE_DIR') && file_exists(INCLUDE_DIR . 'class.plugin.php')) {
    require_once INCLUDE_DIR . 'class.plugin.php';
}

if (file_exists(__DIR__ . '/config.php')) {
    require_once __DIR__ . '/config.php';
}

use CustomCssLoader\Context\ContextDetectorInterface;
use CustomCssLoader\Context\ProductionContextDetector;
use CustomCssLoader\CssLoaderOrchestrator;
use CustomCssLoader\Discovery\CssFileDiscoveryInterface;
use CustomCssLoader\Discovery\FilesystemCssDiscovery;
use CustomCssLoader\Injection\HtmlPageResponse;
use CustomCssLoader\Injection\OutputBufferInjectionStrategy;
use CustomCssLoader\Rendering\HtmlCssRenderer;

/**
 * Output buffer callback for CSS injection.
 *
 * This function is called when the output buffer is flushed, usually at the end
 * of the request. It injects what bootstrap() prepared; without that the buffer
 * passes through unchanged, as does every response that is not an HTML page.
 *
 * Security: Wrapped in try-catch to prevent output buffer crashes.
 *
 * @param string $buffer The output buffer contents
 * @return string Modified buffer with CSS injected
 */
function custom_css_loader_ob_callback(string $buffer): string
{
    try {
        return CustomCssLoaderPlugin::injectPreparedCss($buffer);
    } catch (\Throwable $e) {
        error_log(sprintf(
            '[Custom CSS Loader] Output buffer callback failed: %s in %s:%d',
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        ));
    }

    return $buffer;
}

class CustomCssLoaderPlugin extends Plugin
{
    /** @var string */
    public $config_class = 'CustomCssLoaderConfig';

    // CSS directory relative to osTicket root
    public const CSS_DIR = 'assets/custom/css';

    private ?ContextDetectorInterface $contextDetector = null;
    private ?CssFileDiscoveryInterface $discovery = null;

    /**
     * What bootstrap() prepared for the output buffer callback. A static property,
     * because PHP releases objects held only by global variables before it flushes
     * the output buffer at the end of the request, while static properties stay.
     */
    private static ?CssLoaderOrchestrator $preparedOrchestrator = null;

    /** Output buffer level of the buffer bootstrap() started, null before that */
    private static ?int $bufferLevel = null;

    /**
     * Whether the Composer autoloader loaded and provides the src/ classes.
     */
    public static function isAutoloaderAvailable(): bool
    {
        return !defined('CUSTOM_CSS_LOADER_UNAVAILABLE');
    }

    /**
     * Only one instance of this plugin makes sense (osTicket plugin API).
     */
    public function isMultiInstance(): bool
    {
        return false;
    }

    /**
     * Bootstrap plugin - called when osTicket initializes.
     *
     * Note: During bootstrap(), the global $ost variable is not yet set.
     * CSS injection happens via an output buffer callback, started here and only if there
     * are stylesheets for this request. osTicket calls this before it sends any output.
     * Runs on every request, so it only reads. Setup work belongs in enable(). There is no
     * pre_upgrade() hook on purpose: osTicket 1.17/1.18 call it on every page load, too.
     */
    public function bootstrap(): void
    {
        // osTicket calls this once per active instance on the same object. A disabled one
        // returns early and leaves what an enabled one prepared.
        // Missing autoloader was already logged when this file was included
        if (!self::isAutoloaderAvailable() || !$this->isCssLoadingEnabled()) {
            return;
        }

        $orchestrator = $this->createOrchestrator();
        $orchestrator->prepare();

        if (!$orchestrator->isPrepared()) {
            return;
        }

        self::$preparedOrchestrator = $orchestrator;

        // One buffer, however many instances call this
        if (self::$bufferLevel === null) {
            ob_start('custom_css_loader_ob_callback');
            self::$bufferLevel = ob_get_level();
        }
    }

    /**
     * Inject the CSS links that bootstrap() prepared (called by the output buffer callback).
     *
     * @param string $buffer The output buffer contents
     * @param string[]|null $headers Response headers to judge by, null reads headers_list()
     * @return string The buffer with the links before </head>, unchanged if nothing was prepared
     *                or the response is not an HTML page
     */
    public static function injectPreparedCss(string $buffer, ?array $headers = null): string
    {
        if (self::$preparedOrchestrator === null || !HtmlPageResponse::mayBeChanged($headers ?? headers_list())) {
            return $buffer;
        }

        return self::$preparedOrchestrator->injectIntoBuffer($buffer);
    }

    /**
     * Use another context detector instead of the request-based one.
     *
     * @internal Test seam, public so the tests can reach it
     */
    public function setContextDetector(ContextDetectorInterface $detector): void
    {
        $this->contextDetector = $detector;
    }

    /**
     * Use another discovery service; its base directory becomes the CSS directory.
     *
     * @internal Test seam, public so the tests can reach it
     */
    public function setDiscoveryService(CssFileDiscoveryInterface $discovery): void
    {
        $this->discovery = $discovery;
    }

    /**
     * Called once when the plugin is installed.
     *
     * osTicket ignores the return value, so a failure is also written to the log.
     *
     * @return bool false if the plugin instance could not be created
     */
    public function enable(): bool
    {
        // Folder and demo files first: they need no instance, and there is no second chance
        if ($this->ensureCssDirectory()) {
            $this->copyDemoFilesIfEmpty();
        }

        // Single-instance plugin: create the instance right away
        if (!$this->isMultiInstance() && $this->getNumInstances() === 0) {
            $errors = [];
            $vars = [
                'name' => $this->getName(),
                'isactive' => 1,
                'notes' => 'Auto-created singleton instance'
            ];

            if (!$this->addInstance($vars, $errors)) {
                // osTicket leaves $errors empty when the settings form is invalid
                error_log('[Custom-CSS-Loader] Failed to create the plugin instance: '
                    . ($errors === [] ? 'the settings form did not validate' : implode('; ', $errors)));
                return false;
            }
        }

        return true;
    }

    /**
     * Get the absolute path to the CSS directory.
     *
     * @return string CSS directory path
     */
    public function getCssDirectoryPath(): string
    {
        // Set only when the autoloader works; enable() also runs without it
        if ($this->discovery !== null) {
            return $this->discovery->getBaseDirectory();
        }

        return self::resolveCssDirectoryPath(
            self::pathConstant('ROOT_DIR'),
            self::pathConstant('INCLUDE_DIR')
        );
    }

    /**
     * Value of an osTicket path constant, null if it is not defined or no string.
     */
    private static function pathConstant(string $name): ?string
    {
        $value = defined($name) ? constant($name) : null;

        return is_string($value) ? $value : null;
    }

    /**
     * Resolve <osTicket root>/assets/custom/css, the folder the generated links point to.
     *
     * The root comes from ROOT_DIR, so the path stays right when include/ is moved
     * outside the web root. Only without ROOT_DIR is the parent of INCLUDE_DIR used.
     * Kept in this file because enable() needs it even without the Composer autoloader.
     *
     * @param string|null $rootDir    osTicket's ROOT_DIR, null if not defined
     * @param string|null $includeDir osTicket's INCLUDE_DIR, null if not defined
     * @return string Directory path without trailing slash, '' if neither is known
     */
    public static function resolveCssDirectoryPath(?string $rootDir, ?string $includeDir): string
    {
        if ($rootDir !== null && $rootDir !== '') {
            return rtrim($rootDir, '/') . '/' . self::CSS_DIR;
        }

        if ($includeDir !== null && $includeDir !== '') {
            return dirname($includeDir) . '/' . self::CSS_DIR;
        }

        return '';
    }

    /**
     * Clear the prepared orchestrator.
     *
     * @internal Test seam, public so the tests can reach it
     * @return void
     */
    public static function clearStaticState(): void
    {
        self::$preparedOrchestrator = null;

        if (self::$bufferLevel !== null && ob_get_level() === self::$bufferLevel) {
            ob_end_clean();
        }
        self::$bufferLevel = null;
    }

    /**
     * The "enabled" setting; true when it is not set or there is no config object.
     */
    private function isCssLoadingEnabled(): bool
    {
        $config = $this->getConfig();
        $enabled = $config !== null ? $config->get('enabled') : null;

        return $enabled === null || (bool) $enabled;
    }

    private function createOrchestrator(): CssLoaderOrchestrator
    {
        return new CssLoaderOrchestrator(
            $this->contextDetector ?? new ProductionContextDetector(),
            $this->discovery ?? new FilesystemCssDiscovery($this->getCssDirectoryPath()),
            new HtmlCssRenderer($this->getCssDirectoryUrl()),
            new OutputBufferInjectionStrategy()
        );
    }

    /**
     * Create CSS directory if it doesn't exist.
     *
     * @return bool Success status
     */
    private function ensureCssDirectory(): bool
    {
        $css_dir = $this->getCssDirectoryPath();

        if ($css_dir === '') {
            return false;
        }

        if (!is_dir($css_dir)) {
            if (!@mkdir($css_dir, 0755, true)) {
                error_log('[Custom-CSS-Loader] Failed to create directory: ' . $css_dir);
                return false;
            }
            error_log('[Custom-CSS-Loader] Created CSS directory: ' . $css_dir);
        }

        return true;
    }

    /**
     * Copy demo files to CSS directory if it's empty. The directory must exist.
     */
    private function copyDemoFilesIfEmpty(): void
    {
        $css_dir = $this->getCssDirectoryPath();
        $demo_dir = __DIR__ . '/assets/demo';

        // Check if CSS directory is empty
        $existing_files = glob($css_dir . '/*.css');
        if ($existing_files !== false && $existing_files !== []) {
            return; // Directory not empty, don't overwrite
        }

        // Demo files to copy
        $demo_files = ['custom-staff.css', 'custom-client.css'];

        foreach ($demo_files as $file) {
            $source = $demo_dir . '/' . $file;
            $target = $css_dir . '/' . $file;

            // The target check only guards against a file appearing since the glob() above
            if (file_exists($source) && !file_exists($target)) {
                if (@copy($source, $target)) {
                    error_log('[Custom-CSS-Loader] Copied demo file: ' . $file);
                }
            }
        }
    }

    /**
     * Get the URL path to the CSS directory.
     *
     * @return string CSS directory URL
     */
    private function getCssDirectoryUrl(): string
    {
        if (defined('ROOT_PATH')) {
            return ROOT_PATH . self::CSS_DIR;
        }
        return '/' . self::CSS_DIR;
    }
}
