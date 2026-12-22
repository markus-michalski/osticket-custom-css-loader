<?php

declare(strict_types=1);

namespace CustomCssLoader\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The CI workflow runs with a read-only token, pinned actions and locked dev dependencies.
 */
class CiSetupTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    #[Test]
    public function workflowTokenIsReadOnly(): void
    {
        $workflow = $this->read('.github/workflows/ci.yml');

        // Top level, so every job inherits it
        $this->assertMatchesRegularExpression('/^permissions:\n  contents: read\n(?!  )/m', $workflow);
        // Block or flow style, quoted or not
        $this->assertDoesNotMatchRegularExpression(
            '/^\s*(?:permissions:\s*\{[^}]*)?\b[\w-]+:\s*["\']?write\b|write-all/m',
            $workflow
        );
    }

    #[Test]
    public function everyActionIsPinnedToACommitSha(): void
    {
        $workflow = $this->read('.github/workflows/ci.yml');

        preg_match_all('/^\s*(?:-\s*)?uses:\s*(\S+)(.*)$/m', $workflow, $matches, PREG_SET_ORDER);
        $this->assertNotEmpty($matches);

        foreach ($matches as [, $reference, $rest]) {
            $this->assertMatchesRegularExpression('/^[\w.-]+\/[\w.-]+@[0-9a-f]{40}$/', $reference);
            // Dependabot keeps the version comment next to the SHA up to date
            $this->assertMatchesRegularExpression('/^\s*# v?\d+\.\d+\.\d+$/', $rest, $reference);
        }
    }

    #[Test]
    public function workflowDoesNotTriggerOnMissingDevelopBranch(): void
    {
        preg_match_all('/^\s*branches:\s*\[(.*)\]$/m', $this->read('.github/workflows/ci.yml'), $matches);
        $this->assertCount(2, $matches[1]);

        foreach ($matches[1] as $branches) {
            $this->assertStringContainsString('main', $branches);
            $this->assertStringNotContainsString('develop', $branches);
        }
    }

    #[Test]
    public function dependabotUpdatesActionsAndComposer(): void
    {
        $config = $this->read('.github/dependabot.yml');

        $this->assertMatchesRegularExpression('/^\s*- package-ecosystem: "?github-actions"?$/m', $config);
        $this->assertMatchesRegularExpression('/^\s*- package-ecosystem: "?composer"?$/m', $config);
        // PHPUnit 11 needs PHP 8.2, the lock resolves for 8.1
        $this->assertMatchesRegularExpression(
            '/^\s*- dependency-name: "?phpunit\/phpunit"?\n\s+update-types: \["version-update:semver-major"\]$/m',
            $config
        );
    }

    #[Test]
    public function devDependenciesAreLockedForTheLowestSupportedPhp(): void
    {
        $this->assertFileExists($this->root . '/composer.lock');
        $this->assertDoesNotMatchRegularExpression('/^\/?composer\.lock$/m', $this->read('.gitignore'));

        /** @var array{require: array{php: string}, config: array{platform?: array{php?: string}}} $composer */
        $composer = json_decode($this->read('composer.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('>=8.1', $composer['require']['php']);
        // The lock resolves for PHP 8.1, so every CI run installs the same versions
        $this->assertSame('8.1', $composer['config']['platform']['php'] ?? null);

        // CI fails when composer.json and composer.lock drift apart
        $this->assertMatchesRegularExpression(
            '/^\s+run: composer validate --strict$/m',
            $this->read('.github/workflows/ci.yml')
        );
    }

    #[Test]
    public function everyContainerImageIsPinnedToADigest(): void
    {
        preg_match_all('/^.*\bdocker run\b.*$/m', $this->read('.github/workflows/ci.yml'), $matches);
        $this->assertNotEmpty($matches[0]);

        foreach ($matches[0] as $line) {
            $this->assertMatchesRegularExpression('/@sha256:[0-9a-f]{64}\b/', $line);
        }
    }

    private function read(string $path): string
    {
        $content = file_get_contents($this->root . '/' . $path);
        $this->assertIsString($content, $path);

        return $content;
    }
}
