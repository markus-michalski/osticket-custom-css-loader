<?php

declare(strict_types=1);

namespace CustomCssLoader\Context;

/**
 * Production context detector using osTicket constants and request paths.
 *
 * Detection priority:
 * 1. osTicket constants (OSTSCPINC, OSTCLIENTINC) - most reliable
 * 2. Request path analysis - fallback during early bootstrap
 *
 * @author Markus Michalski
 * @license GPL-2.0-or-later
 */
class ProductionContextDetector implements ContextDetectorInterface
{
    /**
     * Scripts that include osTicket but never render a full page: downloads, images,
     * fragments for the browser and the command line scripts.
     */
    private const NON_PAGE_SCRIPTS = [
        'ajax.php',
        'autocron.php',
        'avatar.php',
        'captcha.php',
        'cron.php',
        'export.php',
        'file.php',
        'http.php',
        'logo.php',
        'manage.php',
        'pipe.php',
    ];

    /**
     * @param array<string, mixed>|null $server Server variables to read instead of
     *                                          $_SERVER, null reads $_SERVER on each call
     * @param string|null $rootPath URL path of the helpdesk, null reads ROOT_PATH
     */
    public function __construct(
        private readonly ?array $server = null,
        private readonly ?string $rootPath = null
    ) {
    }

    /**
     * Detect the current context.
     *
     * @return string|null 'staff', 'client', or null (API/CLI/unknown)
     */
    public function detect(): ?string
    {
        if ($this->isStaff()) {
            return self::CONTEXT_STAFF;
        }

        if ($this->isClient()) {
            return self::CONTEXT_CLIENT;
        }

        return null;
    }

    /**
     * Check if current context is staff panel.
     *
     * @return bool
     */
    public function isStaff(): bool
    {
        if ($this->isNoPageRequest()) {
            return false;
        }

        // Check constant first (may be set after bootstrap)
        if (defined('OSTSCPINC')) {
            return true;
        }

        // Fallback: detect via request path (works during bootstrap)
        $script = $this->getScriptName();

        return str_contains($script, '/scp/');
    }

    /**
     * Check if current context is client portal.
     *
     * @return bool
     */
    public function isClient(): bool
    {
        if ($this->isNoPageRequest()) {
            return false;
        }

        // Check constant first (may be set after bootstrap)
        if (defined('OSTCLIENTINC')) {
            return true;
        }

        // Fallback: detect via request path
        $script = $this->getScriptName();

        // Exclude staff panel and API
        if (str_contains($script, '/scp/') || str_contains($script, '/api/')) {
            return false;
        }

        // Must be a PHP file request (not static assets)
        return str_ends_with($script, '.php');
    }

    private function isNoPageRequest(): bool
    {
        if (in_array(basename($this->getScriptName()), self::NON_PAGE_SCRIPTS, true)) {
            return true;
        }

        // The panel scripts also deliver exports, some of them streamed and large
        $query = ($this->server ?? $_SERVER)['QUERY_STRING'] ?? '';
        parse_str(is_string($query) ? $query : '', $parameters);

        return ($parameters['a'] ?? null) === 'export';
    }

    /**
     * Get the script name from server variables, relative to the helpdesk, so that the
     * installation folder cannot look like the staff panel or the API.
     *
     * @return string
     */
    private function getScriptName(): string
    {
        $value = ($this->server ?? $_SERVER)['SCRIPT_NAME'] ?? '';

        // On the command line the script name is the path as typed, often a relative one
        $script = '/' . ltrim(is_string($value) ? $value : '', '/');
        $root = $this->rootPath ?? (defined('ROOT_PATH') ? (string) ROOT_PATH : '/');

        return str_starts_with($script, $root) ? '/' . substr($script, strlen($root)) : $script;
    }
}
