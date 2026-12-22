<?php

declare(strict_types=1);

namespace CustomCssLoader\Injection;

/**
 * Decides from the response headers whether a response may be changed.
 *
 * Only HTML pages that are shown in the browser may get stylesheet links. A download
 * or a response with a declared length has to reach the client byte for byte.
 *
 * @author Markus Michalski
 * @license GPL-2.0-or-later
 */
final class HtmlPageResponse
{
    /**
     * @param string[] $headers Response headers as headers_list() returns them
     */
    public static function mayBeChanged(array $headers): bool
    {
        foreach ($headers as $header) {
            [$name, $value] = array_pad(explode(':', $header, 2), 2, '');
            $value = strtolower(trim($value));

            $unchangeable = match (strtolower(trim($name))) {
                'content-type' => !str_starts_with($value, 'text/html'),
                // Sent as a file, whether it is offered for download or shown inline
                'content-disposition' => true,
                'content-length' => true,
                default => false,
            };

            if ($unchangeable) {
                return false;
            }
        }

        // Without a Content-Type header PHP sends its default, which is HTML
        return true;
    }
}
