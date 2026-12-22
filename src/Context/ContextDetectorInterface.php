<?php

declare(strict_types=1);

namespace CustomCssLoader\Context;

/**
 * Interface for detecting the current osTicket context (staff/client).
 *
 * The plugin uses ProductionContextDetector (osTicket constants and request path);
 * tests pass their own implementation to the plugin.
 *
 * @author Markus Michalski
 * @license GPL-2.0-or-later
 */
interface ContextDetectorInterface
{
    public const CONTEXT_STAFF = 'staff';
    public const CONTEXT_CLIENT = 'client';

    /**
     * Detect the current context.
     *
     * @return string|null 'staff', 'client', or null (API/CLI/unknown)
     */
    public function detect(): ?string;

    /**
     * Check if current context is staff panel.
     *
     * @return bool
     */
    public function isStaff(): bool;

    /**
     * Check if current context is client portal.
     *
     * @return bool
     */
    public function isClient(): bool;
}
