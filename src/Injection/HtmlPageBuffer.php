<?php

declare(strict_types=1);

namespace CustomCssLoader\Injection;

/**
 * Handles the pieces of an output buffer that was started with a chunk size.
 *
 * An HTML page is held back until it is complete, so that it can be changed as a whole.
 * Everything else is passed on as PHP hands it over. That keeps output written in pieces
 * out of memory, but not a file sent with readfile() or fpassthru(): PHP passes it to
 * the buffer as one piece. Holding the page back also keeps the response headers open
 * while it is being written.
 *
 * @author Markus Michalski
 * @license GPL-2.0-or-later
 */
final class HtmlPageBuffer
{
    private string $page = '';

    /**
     * @param string   $piece   What PHP hands to the output buffer callback
     * @param int      $phase   The PHP_OUTPUT_HANDLER_* flags of this call
     * @param string[] $headers Response headers as headers_list() returns them
     * @param \Closure(string): string $change Applied once to the complete page
     * @return string What to send now
     */
    public function handle(string $piece, int $phase, array $headers, \Closure $change): string
    {
        // ob_clean() and friends throw away what was written so far
        if (($phase & PHP_OUTPUT_HANDLER_CLEAN) !== 0) {
            $this->page = '';

            return '';
        }

        if (!HtmlPageResponse::mayBeChanged($headers)) {
            $held = $this->page;
            $this->page = '';

            return $held . $piece;
        }

        $this->page .= $piece;

        if (($phase & PHP_OUTPUT_HANDLER_FINAL) === 0) {
            return '';
        }

        $page = $this->page;
        $this->page = '';

        return $change($page);
    }
}
