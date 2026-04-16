<?php

declare(strict_types=1);

namespace Maurice2k\MezzioDoctrine\Test\Factory;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Maurice2k\MezzioDoctrine\Factory\EntityManagerFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

class EntityManagerFactoryTest extends TestCase
{
    private EntityManagerFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new EntityManagerFactory();
    }

    private function makeConnection(): Connection
    {
        return $this->createStub(Connection::class);
    }

    private function makeConfiguration(): Configuration
    {
        $config = new Configuration();
        $config->setMetadataDriverImpl(new AttributeDriver([]));
        $config->setProxyDir(sys_get_temp_dir());
        $config->setProxyNamespace('TestProxies');
        return $config;
    }

    private function makeContainer(array $config, array $services = []): ContainerInterface
    {
        $container = $this->createStub(ContainerInterface::class);

        $container->method('get')
            ->willReturnCallback(function (string $id) use ($config, $services): mixed {
                if ($id === 'config') {
                    return $config;
                }
                if (isset($services[$id])) {
                    return $services[$id];
                }
                throw new \RuntimeException("Service not found: $id");
            });

        return $container;
    }

    public function testReturnsEntityManager(): void
    {
        $container = $this->makeContainer(
            config: ['doctrine' => ['entity_manager' => ['orm_default' => []]]],
            services: [
                'doctrine.connection.orm_default'    => $this->makeConnection(),
                'doctrine.configuration.orm_default' => $this->makeConfiguration(),
                'doctrine.event_manager.orm_default' => new EventManager(),
            ],
        );

        $result = ($this->factory)($container, 'doctrine.entity_manager.orm_default');
        $this->assertInstanceOf(EntityManager::class, $result);
    }

    public function testFetchesSubServicesUsingEntityManagerKey(): void
    {
        $connection    = $this->makeConnection();
        $configuration = $this->makeConfiguration();
        $eventManager  = new EventManager();

        $fetchedIds = [];
        $container  = $this->createStub(ContainerInterface::class);
        $container->method('get')
            ->willReturnCallback(function (string $id) use (
                $connection, $configuration, $eventManager, &$fetchedIds
            ): mixed {
                $fetchedIds[] = $id;
                return match ($id) {
                    'config' => ['doctrine' => ['entity_manager' => ['orm_reporting' => []]]],
                    'doctrine.connection.orm_reporting'    => $connection,
                    'doctrine.configuration.orm_reporting' => $configuration,
                    'doctrine.event_manager.orm_reporting' => $eventManager,
                    default => throw new \RuntimeException("Unexpected: $id"),
                };
            });

        ($this->factory)($container, 'doctrine.entity_manager.orm_reporting');

        $this->assertContains('doctrine.connection.orm_reporting', $fetchedIds);
        $this->assertContains('doctrine.configuration.orm_reporting', $fetchedIds);
        $this->assertContains('doctrine.event_manager.orm_reporting', $fetchedIds);
    }

    public function testCustomCrossReferencedConnection(): void
    {
        // entity_manager.orm_reporting uses connection.shared instead of connection.orm_reporting
        $connection    = $this->makeConnection();
        $configuration = $this->makeConfiguration();
        $eventManager  = new EventManager();

        $container = $this->makeContainer(
            config: [
                'doctrine' => [
                    'entity_manager' => [
                        'orm_reporting' => [
                            'connection'    => 'shared',
                            'configuration' => 'orm_reporting',
                            'event_manager' => 'orm_reporting',
                        ],
                    ],
                ],
            ],
            services: [
                'doctrine.connection.shared'             => $connection,
                'doctrine.configuration.orm_reporting'   => $configuration,
                'doctrine.event_manager.orm_reporting'   => $eventManager,
            ],
        );

        $result = ($this->factory)($container, 'doctrine.entity_manager.orm_reporting');
        $this->assertInstanceOf(EntityManager::class, $result);
    }

    public function testDifferentEntityManagersAreIndependent(): void
    {
        $conn1  = $this->makeConnection();
        $conn2  = $this->makeConnection();
        $config = $this->makeConfiguration();
        $em     = new EventManager();

        $makeContainer = function (string $key, Connection $conn) use ($config, $em): ContainerInterface {
            $container = $this->createStub(ContainerInterface::class);
            $container->method('get')
                ->willReturnCallback(fn(string $id) => match ($id) {
                    'config' => ['doctrine' => ['entity_manager' => [$key => []]]],
                    "doctrine.connection.$key"    => $conn,
                    "doctrine.configuration.$key" => $config,
                    "doctrine.event_manager.$key" => $em,
                    default => throw new \RuntimeException("Unexpected: $id"),
                });
            return $container;
        };

        $em1 = ($this->factory)($makeContainer('orm_default', $conn1), 'doctrine.entity_manager.orm_default');
        $em2 = ($this->factory)($makeContainer('orm_reporting', $conn2), 'doctrine.entity_manager.orm_reporting');

        $this->assertNotSame($em1, $em2);
    }
}
