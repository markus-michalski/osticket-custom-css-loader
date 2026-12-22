<?php

declare(strict_types=1);

namespace CustomCssLoader\Discovery;

/**
 * Immutable value object representing a discovered CSS file.
 *
 * Note: Using readonly properties instead of readonly class for PHP 8.1 compatibility.
 *
 * @author Markus Michalski
 * @license GPL-2.0-or-later
 */
class CssFileInfo
{
    /**
     * Allowed filenames: letters, digits, hyphens and underscores, starting with a
     * letter or digit, ending in .css. Keeps quotes, paths and markup out of the link tags.
     */
    private const FILENAME_PATTERN = '/^[a-zA-Z0-9][a-zA-Z0-9_-]*\.css$/D';

    public function __construct(
        public readonly string $path,
        public readonly string $filename,
        public readonly int $mtime
    ) {
    }

    /**
     * Create a CssFileInfo from a file path.
     *
     * @param string $path Absolute path to the CSS file
     * @return self
     * @throws \InvalidArgumentException If the file does not exist
     */
    public static function fromPath(string $path): self
    {
        if (!file_exists($path)) {
            throw new \InvalidArgumentException(
                sprintf('CSS file does not exist: %s', $path)
            );
        }

        return new self(
            path: $path,
            filename: basename($path),
            mtime: filemtime($path) ?: 0
        );
    }

    /**
     * Check a filename against the allowlist that discovery and rendering share.
     *
     * @param string $filename Filename to validate
     * @return bool True if valid, false otherwise
     */
    public static function isValidFilename(string $filename): bool
    {
        return preg_match(self::FILENAME_PATTERN, $filename) === 1;
    }

    /**
     * A file name or path for a log message: control characters escaped, so that
     * one entry stays one line.
     */
    public static function forLog(string $name): string
    {
        return addcslashes($name, "\0..\37\177");
    }
}
