<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Unit;

use CustomCssLoader\Context\ProductionContextDetector;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * src/ goes into the release ZIP, so it holds production code only.
 */
class ShippedCodeTest extends TestCase
{
    #[Test]
    public function everyClassInSrcIsUsedByProductionCode(): void
    {
        $root = dirname(__DIR__, 2);
        $sources = [];
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root . '/src', \FilesystemIterator::SKIP_DOTS)
        );
        /** @var \SplFileInfo $file */
        foreach ($files as $file) {
            // Without comments: a class named in a comment is not used by it
            $sources[$file->getPathname()] = php_strip_whitespace($file->getPathname());
        }
        foreach (['class.CustomCssLoaderPlugin.php', 'config.php'] as $entry) {
            $sources[$root . '/' . $entry] = php_strip_whitespace($root . '/' . $entry);
        }

        $unused = [];
        foreach (array_keys($sources) as $path) {
            if (!str_starts_with($path, $root . '/src/')) {
                continue;
            }
            $class = basename($path, '.php');
            $others = implode("\n", array_diff_key($sources, [$path => true]));
            // A test double has no user outside the tests, whatever it is called
            if (preg_match('/\b' . $class . '\b/', $others) !== 1) {
                $unused[] = $class;
            }
        }

        $this->assertSame([], $unused);
        $this->assertStringNotContainsString('CustomCssLoader\\Tests', implode("\n", $sources));
        $this->assertFalse(class_exists('CustomCssLoader\\Context\\TestContextDetector'));
    }

    #[Test]
    public function productionContextDetectorHasNoTestSetter(): void
    {
        $this->assertFalse(method_exists(ProductionContextDetector::class, 'setServerVariables'));
    }
}
