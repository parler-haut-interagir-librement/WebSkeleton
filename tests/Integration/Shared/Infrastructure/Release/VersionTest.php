<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Release;

use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The version parameter of config/services.yaml, given to Twig as the version global, is the last version that
 * CHANGELOG.md publishes: a release that forgets to move it fails here.
 */
#[CoversNothing]
final class VersionTest extends KernelTestCase
{
    public function testTheVersionParameterIsTheLastPublishedVersion(): void
    {
        self::bootKernel();

        self::assertSame($this->lastPublishedVersion(), self::getContainer()->getParameter('version'));
    }

    private function lastPublishedVersion(): string
    {
        $changelog = file_get_contents(\dirname(__DIR__, 5).'/CHANGELOG.md');
        self::assertIsString($changelog);
        self::assertSame(1, preg_match('/^## \[(\d+\.\d+\.\d+(?:-[0-9A-Za-z.]+)?)\] - \d{4}-\d{2}-\d{2}$/m', $changelog, $match));

        return $match[1];
    }
}
