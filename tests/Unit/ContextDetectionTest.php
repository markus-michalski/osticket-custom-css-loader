<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Unit;

use CustomCssLoader\Context\ContextDetectorInterface;
use CustomCssLoader\Context\ProductionContextDetector;
use CustomCssLoader\Context\TestContextDetector;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests for Staff/Client context detection
 */
class ContextDetectionTest extends TestCase
{
    #[Test]
    public function testContextDetectorInterface(): void
    {
        $detector = new TestContextDetector('staff');

        $this->assertEquals(ContextDetectorInterface::CONTEXT_STAFF, $detector->detect());
        $this->assertTrue($detector->isStaff());
        $this->assertFalse($detector->isClient());
    }

    #[Test]
    public function testContextDetectorWithoutContextMatchesNeither(): void
    {
        $detector = new TestContextDetector(null);

        $this->assertNull($detector->detect());
        $this->assertFalse($detector->isStaff());
        $this->assertFalse($detector->isClient());
    }

    #[Test]
    public function testContextDetectorCanBeChanged(): void
    {
        $detector = new TestContextDetector('staff');
        $detector->setContext('client');

        $this->assertEquals('client', $detector->detect());
        $this->assertFalse($detector->isStaff());
        $this->assertTrue($detector->isClient());
    }

    #[Test]
    public function productionContextDetectorWithServerOverride(): void
    {
        $detector = new ProductionContextDetector();

        // Simulate staff panel request
        $detector->setServerVariables(['SCRIPT_NAME' => '/scp/tickets.php']);
        $this->assertTrue($detector->isStaff());
        $this->assertFalse($detector->isClient());

        // Simulate client portal request
        $detector->setServerVariables(['SCRIPT_NAME' => '/tickets.php']);
        $this->assertFalse($detector->isStaff());
        $this->assertTrue($detector->isClient());

        // Simulate API request
        $detector->setServerVariables(['SCRIPT_NAME' => '/api/tickets.json']);
        $this->assertFalse($detector->isStaff());
        $this->assertFalse($detector->isClient());
        $this->assertNull($detector->detect());
    }
}
