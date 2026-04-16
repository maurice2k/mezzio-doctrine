<?php

declare(strict_types=1);

namespace Maurice2k\MezzioDoctrine\Test\Factory;

use Maurice2k\MezzioDoctrine\Factory\AbstractFactory;
use Maurice2k\MezzioDoctrine\Factory\Dto\ServiceName;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

class AbstractFactoryTest extends TestCase
{
    private AbstractFactory $factory;

    protected function setUp(): void
    {
        // Concrete stub that exposes protected methods for testing
        $this->factory = new class extends AbstractFactory {
            protected function getDefaultConfig(ServiceName $serviceName): array
            {
                return ['default_key' => 'default_value', 'nested' => ['a' => 1, 'b' => 2]];
            }

            public function exposeResolveServiceName(?string $requestedName = null): ServiceName
            {
                return $this->resolveServiceName($requestedName);
            }

            public function exposeNormalizeCategory(string $category): string
            {
                return $this->normalizeCategory($category);
            }

            public function exposeGetConfig(ContainerInterface $container, string $category, ServiceName $serviceName): array
            {
                return $this->getConfig($container, $category, $serviceName);
            }
        };
    }

    // --- resolveServiceName ---

    public function testResolveServiceNameWithDoctrinePattern(): void
    {
        $sn = $this->factory->exposeResolveServiceName('doctrine.connection.orm_reporting');
        $this->assertSame('connection', $sn->category);
        $this->assertSame('orm_reporting', $sn->key);
    }

    public function testResolveServiceNameWithDoctrinePatternOrmDefault(): void
    {
        $sn = $this->factory->exposeResolveServiceName('doctrine.entity_manager.orm_default');
        $this->assertSame('entity_manager', $sn->category);
        $this->assertSame('orm_default', $sn->key);
    }

    public function testResolveServiceNameDerivesFromFqcnClassName(): void
    {
        // FQCN: last segment is extracted via strrpos + 1, then snake_cased
        // Doctrine\DBAL\Connection -> 'Connection' -> 'connection'
        $sn = $this->factory->exposeResolveServiceName(\Doctrine\DBAL\Connection::class);
        $this->assertSame('connection', $sn->category);
        $this->assertSame('orm_default', $sn->key);
    }

    public function testResolveServiceNameDoctrinePatternWithDifferentKey(): void
    {
        $sn = $this->factory->exposeResolveServiceName('doctrine.driver.my_driver');
        $this->assertSame('driver', $sn->category);
        $this->assertSame('my_driver', $sn->key);
    }

    // --- normalizeCategory ---

    public function testNormalizeCategoryFromFqcn(): void
    {
        $this->assertSame('entity_manager', $this->factory->exposeNormalizeCategory('Doctrine\\ORM\\EntityManager'));
    }

    public function testNormalizeCategoryFromSimpleClass(): void
    {
        $this->assertSame('connection', $this->factory->exposeNormalizeCategory('Connection'));
    }

    public function testNormalizeCategoryAlreadyNormalized(): void
    {
        $this->assertSame('entity_manager', $this->factory->exposeNormalizeCategory('entity_manager'));
    }

    // --- getConfig ---

    private function makeContainerStub(array $config): ContainerInterface
    {
        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')->willReturnCallback(
            fn(string $id) => $id === 'config' ? $config : throw new \RuntimeException("Unexpected: $id")
        );
        return $container;
    }

    public function testGetConfigThrowsWhenNoDoctrineKey(): void
    {
        $container = $this->makeContainerStub([]);
        $sn = new ServiceName('connection', 'orm_default');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No doctrine configuration found');
        $this->factory->exposeGetConfig($container, 'connection', $sn);
    }

    public function testGetConfigThrowsOnCategoryMismatch(): void
    {
        $container = $this->makeContainerStub(['doctrine' => []]);
        $sn = new ServiceName('connection', 'orm_default');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Category mismatch');
        $this->factory->exposeGetConfig($container, 'event_manager', $sn);
    }

    public function testGetConfigMergesDefaultsWithUserConfig(): void
    {
        $container = $this->makeContainerStub([
            'doctrine' => [
                'connection' => [
                    'orm_default' => [
                        'default_key' => 'overridden',
                        'nested' => ['b' => 99],
                    ],
                ],
            ],
        ]);
        $sn = new ServiceName('connection', 'orm_default');
        $result = $this->factory->exposeGetConfig($container, 'connection', $sn);

        $this->assertSame('overridden', $result['default_key']);
        $this->assertSame(1, $result['nested']['a']);
        $this->assertSame(99, $result['nested']['b']);
    }

    public function testGetConfigUsesDefaultsWhenNoUserConfigPresent(): void
    {
        $container = $this->makeContainerStub(['doctrine' => []]);
        $sn = new ServiceName('connection', 'orm_default');
        $result = $this->factory->exposeGetConfig($container, 'connection', $sn);

        $this->assertSame('default_value', $result['default_key']);
    }

    public function testGetConfigAcceptsFqcnCategory(): void
    {
        $container = $this->makeContainerStub([
            'doctrine' => [
                'connection' => [
                    'orm_default' => ['default_key' => 'from_fqcn'],
                ],
            ],
        ]);
        $sn = new ServiceName('connection', 'orm_default');
        $result = $this->factory->exposeGetConfig($container, 'Doctrine\\DBAL\\Connection', $sn);

        $this->assertSame('from_fqcn', $result['default_key']);
    }
}
