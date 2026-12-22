<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Support;

/**
 * Runs a PHP script in its own process and cleans up temporary directories.
 */
trait PluginProcess
{
    /**
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function runPhpScript(string $script, string $errorFile): array
    {
        // stderr goes to a file so that a chatty child cannot block on a full pipe
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=stderr', $script],
            [1 => ['pipe', 'w'], 2 => ['file', $errorFile, 'w']],
            $pipes
        );
        self::assertIsResource($process);

        $stdout = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $exit = proc_close($process);

        return ['exit' => $exit, 'stdout' => $stdout, 'stderr' => (string) file_get_contents($errorFile)];
    }

    /**
     * Delete a file or directory tree; symlinks are removed, not followed.
     */
    private function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);

            return;
        }

        if (!is_dir($path)) {
            return;
        }

        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
            $this->remove($path . '/' . $entry);
        }
        rmdir($path);
    }
}
