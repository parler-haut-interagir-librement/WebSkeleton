<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Persistence\Doctrine;

use App\Account\Infrastructure\Persistence\Doctrine\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Mapping\MappingDriver;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\MappedSuperclass;
use Doctrine\Persistence\Mapping\Driver\MappingDriverChain;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\CoversNothing;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The entities of src/ reach Doctrine by the container scan (auto_discover_entities in config/packages/doctrine.yaml),
 * not by a mapping per context: no namespace of App is mapped by hand, and every class of src/ that carries #[Entity]
 * or #[MappedSuperclass] is read from its attributes, wherever it lies.
 */
#[CoversNothing]
final class EntityDiscoveryTest extends KernelTestCase
{
    public function testNoNamespaceOfTheApplicationIsMappedByHand(): void
    {
        $chain = $this->driverChain();

        $namespaces = array_keys($chain->getDrivers());
        self::assertSame([], array_values(array_filter(
            $namespaces,
            static fn (string $namespace): bool => str_starts_with($namespace, 'App\\'),
        )), 'An application namespace is mapped by hand: remove its entry from doctrine.orm.mappings.');
    }

    public function testTheDiscoveredEntitiesAreReadFromTheirAttributes(): void
    {
        $default = $this->driverChain()->getDefaultDriver();

        self::assertInstanceOf(AttributeDriver::class, $default);
        self::assertContains(User::class, $default->getAllClassNames());
    }

    public function testEveryEntityOfSrcIsMapped(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $mapped = array_values(array_filter(
            array_map(
                static fn (ClassMetadata $metadata): string => $metadata->getName(),
                $entityManager->getMetadataFactory()->getAllMetadata(),
            ),
            static fn (string $class): bool => str_starts_with($class, 'App\\'),
        ));
        sort($mapped);

        $entities = $this->entityClassesOfSrc();

        self::assertContains(User::class, $entities);
        self::assertSame($entities, $mapped);
    }

    private function driverChain(): MappingDriverChain
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        // DoctrineBundle wraps the chain of the entity manager, to hand it the services of the identifier generators.
        $driver = $entityManager->getConfiguration()->getMetadataDriverImpl();
        self::assertInstanceOf(MappingDriver::class, $driver);
        $chain = $driver->getDriver();
        self::assertInstanceOf(MappingDriverChain::class, $chain);

        return $chain;
    }

    /**
     * The classes of src/ that carry #[Entity] or #[MappedSuperclass], found from their files by PSR-4.
     *
     * @return list<string>
     */
    private function entityClassesOfSrc(): array
    {
        $projectDir = self::getContainer()->getParameter('kernel.project_dir');
        self::assertIsString($projectDir);

        $src = $projectDir.'/src/';
        $entities = [];
        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ('php' !== $file->getExtension()) {
                continue;
            }

            $class = 'App\\'.str_replace('/', '\\', substr($file->getPathname(), \strlen($src), -4));
            if (!class_exists($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);
            if ([] !== $reflection->getAttributes(Entity::class) || [] !== $reflection->getAttributes(MappedSuperclass::class)) {
                $entities[] = $class;
            }
        }
        sort($entities);

        return $entities;
    }
}
