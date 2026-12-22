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
    public function srcHoldsNoTestOnlyClass(): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src', \FilesystemIterator::SKIP_DOTS)
        );

        $testFiles = [];
        foreach ($files as $file) {
            if (preg_match('/(Test|Mock|Fake|Stub)\w*\.php$/', $file->getFilename()) === 1) {
                $testFiles[] = $file->getFilename();
            }
        }

        $this->assertSame([], $testFiles);
        $this->assertFalse(class_exists('CustomCssLoader\\Context\\TestContextDetector'));
    }

    #[Test]
    public function productionContextDetectorHasNoTestSetter(): void
    {
        $this->assertFalse(method_exists(ProductionContextDetector::class, 'setServerVariables'));
    }
}
