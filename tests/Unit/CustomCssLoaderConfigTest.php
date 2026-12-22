<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Unit;

use BooleanField;
use CustomCssLoaderConfig;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The settings form: one switch that is on by default.
 */
class CustomCssLoaderConfigTest extends TestCase
{
    #[Test]
    public function theEnableSwitchIsACheckboxThatIsOnByDefault(): void
    {
        $field = (new CustomCssLoaderConfig())->getOptions()['enabled'];

        $this->assertInstanceOf(BooleanField::class, $field);
        $this->assertSame('enabled', $field->get('id'));
        $this->assertTrue($field->get('default'));
        $this->assertSame('Enable Custom CSS Loader', $field->get('label'));
    }

    #[Test]
    public function theSwitchDescriptionNamesTheFolderAndTheFilenameRules(): void
    {
        $field = (new CustomCssLoaderConfig())->getOptions()['enabled'];
        $configuration = $field->get('configuration');

        $this->assertIsArray($configuration);
        $this->assertIsString($configuration['desc']);
        $this->assertStringContainsString('assets/custom/css/', $configuration['desc']);
        $this->assertStringContainsString('"staff"', $configuration['desc']);
        $this->assertStringContainsString('"client"', $configuration['desc']);
    }

    #[Test]
    public function withoutOsTicketTranslationTextsStayAsTheyAre(): void
    {
        // The test mocks have no Plugin::translate(), like an osTicket without it
        [$__, $_N] = CustomCssLoaderConfig::translate();

        $this->assertSame('Enable Custom CSS Loader', $__('Enable Custom CSS Loader'));
        $this->assertSame('one file', $_N('one file', 'many files', 1));
        $this->assertSame('many files', $_N('one file', 'many files', 2));
        $this->assertSame('many files', $_N('one file', 'many files', 0));
    }
}
