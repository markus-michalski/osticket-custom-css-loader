<?php

declare(strict_types=1);

namespace CustomCssLoader\Injection;

/**
 * Interface for CSS injection strategies.
 *
 * The plugin injects through the output buffer callback that it starts when its
 * file is included (OutputBufferInjectionStrategy).
 *
 * @author Markus Michalski
 * @license GPL-2.0-or-later
 */
interface InjectionStrategyInterface
{
    /**
     * Inject CSS link tags into the buffer/output.
     *
     * @param string $buffer The current output buffer
     * @param string[] $cssLinks Array of HTML link tags to inject
     * @return string Modified buffer
     */
    public function inject(string $buffer, array $cssLinks): string;
}
