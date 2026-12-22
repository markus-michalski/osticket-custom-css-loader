<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Unit;

use CustomCssLoader\Context\ContextDetectorInterface;
use CustomCssLoader\Context\ProductionContextDetector;
use CustomCssLoader\Tests\Doubles\TestContextDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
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

    /**
     * @return array<string, array{mixed, string|null}>
     */
    public static function scriptNames(): array
    {
        return [
            'staff panel' => ['/scp/tickets.php', 'staff'],
            'staff panel below a subfolder' => ['/support/scp/index.php', 'staff'],
            'client portal' => ['/tickets.php', 'client'],
            'client portal below a subfolder' => ['/support/open.php', 'client'],
            'API' => ['/api/tickets.json', null],
            'PHP file of the API' => ['/api/http.php', null],
            'static asset' => ['/assets/custom/css/my-staff.css', null],
            'file script, which also shows the login page' => ['/file.php', 'client'],
            'ajax' => ['/ajax.php', null],
            'staff ajax' => ['/scp/ajax.php', null],
            'captcha' => ['/captcha.php', null],
            'logo' => ['/logo.php', null],
            'staff logo' => ['/scp/logo.php', null],
            'avatar' => ['/avatar.php', null],
            'export download' => ['/scp/export.php', null],
            'autocron image' => ['/scp/autocron.php', null],
            'command line tool' => ['/var/www/manage.php', null],
            'cron, relative path' => ['cron.php', null],
            'cron, below the current folder' => ['./cron.php', null],
            'mail pipe' => ['pipe.php', null],
            'API, relative path' => ['api/http.php', null],
            'API script, relative path' => ['api/other.php', null],
            'page with a similar name' => ['/profile.php', 'client'],
            'no script name' => [null, null],
            'script name is no string' => [['/scp/index.php'], null],
        ];
    }

    #[Test]
    #[DataProvider('scriptNames')]
    public function productionContextDetectorReadsTheScriptName(mixed $scriptName, ?string $context): void
    {
        $server = $scriptName === null ? [] : ['SCRIPT_NAME' => $scriptName];
        $detector = new ProductionContextDetector($server);

        $this->assertSame($context, $detector->detect());
        $this->assertSame($context === 'staff', $detector->isStaff());
        $this->assertSame($context === 'client', $detector->isClient());
    }

    #[Test]
    public function productionContextDetectorReadsTheRequestWithoutServerVariables(): void
    {
        $previous = $_SERVER['SCRIPT_NAME'] ?? null;
        $_SERVER['SCRIPT_NAME'] = '/scp/tickets.php';

        try {
            $this->assertSame('staff', (new ProductionContextDetector())->detect());
        } finally {
            if ($previous === null) {
                unset($_SERVER['SCRIPT_NAME']);
            } else {
                $_SERVER['SCRIPT_NAME'] = $previous;
            }
        }
    }

    #[Test]
    public function theInstallationPathDoesNotDecideTheContext(): void
    {
        $client = new ProductionContextDetector(['SCRIPT_NAME' => '/api/desk/open.php'], '/api/desk/');
        $api = new ProductionContextDetector(['SCRIPT_NAME' => '/api/desk/api/http.php'], '/api/desk/');
        $staff = new ProductionContextDetector(['SCRIPT_NAME' => '/scp/desk/open.php'], '/scp/desk/');

        $this->assertSame('client', $client->detect());
        $this->assertNull($api->detect());
        $this->assertSame('client', $staff->detect());
    }

    #[Test]
    #[RunInSeparateProcess]
    public function theOsTicketConstantsDoNotTurnOtherScriptsIntoPages(): void
    {
        define('OSTSCPINC', true);
        define('OSTCLIENTINC', true);

        foreach (['/scp/ajax.php', '/logo.php'] as $script) {
            $detector = new ProductionContextDetector(['SCRIPT_NAME' => $script]);

            $this->assertFalse($detector->isStaff());
            $this->assertFalse($detector->isClient());
            $this->assertNull($detector->detect());
        }
        $this->assertSame('staff', (new ProductionContextDetector(['SCRIPT_NAME' => '/scp/index.php']))->detect());
    }
}
