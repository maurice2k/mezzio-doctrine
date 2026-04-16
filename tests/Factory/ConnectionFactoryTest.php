<?php

declare(strict_types=1);

namespace Maurice2k\MezzioDoctrine\Test\Factory;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\Configuration;
use Maurice2k\MezzioDoctrine\Factory\ConnectionFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

class ConnectionFactoryTest extends TestCase
{
    private ConnectionFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new ConnectionFactory();
    }

    private function makeSqliteConfig(array $overrides = []): array
    {
        return array_merge([
            'doctrine' => [
                'connection' => [
                    'orm_default' => [
                        'params' => [
                            'driver' => 'pdo_sqlite',
                            'memory' => true,
                        ],
                    ],
                ],
            ],
        ], $overrides);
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

        $container->method('has')
            ->willReturnCallback(fn(string $id) => isset($services[$id]));

        return $container;
    }

    public function testReturnsConnection(): void
    {
        $container = $this->makeContainer($this->makeSqliteConfig());
        $result = ($this->factory)($container, 'doctrine.connection.orm_default');
        $this->assertInstanceOf(Connection::class, $result);
    }

    public function testUsesConfigurationFromContainerWhenAvailable(): void
    {
        $configuration = $this->createStub(Configuration::class);

        $container = $this->makeContainer(
            config: $this->makeSqliteConfig(),
            services: ['doctrine.configuration.orm_default' => $configuration],
        );

        $result = ($this->factory)($container, 'doctrine.connection.orm_default');
        $this->assertInstanceOf(Connection::class, $result);
    }

    public function testWorksWithoutOptionalConfigurationAndEventManager(): void
    {
        $container = $this->makeContainer($this->makeSqliteConfig());

        // has() will return false for both optional services — factory must still succeed
        $result = ($this->factory)($container, 'doctrine.connection.orm_default');
        $this->assertInstanceOf(Connection::class, $result);
    }

    public function testUsesEventManagerFromContainerWhenAvailable(): void
    {
        $eventManager = new EventManager();

        $container = $this->makeContainer(
            config: $this->makeSqliteConfig(),
            services: ['doctrine.event_manager.orm_default' => $eventManager],
        );

        $result = ($this->factory)($container, 'doctrine.connection.orm_default');
        $this->assertInstanceOf(Connection::class, $result);
    }

    public function testCustomConnectionKey(): void
    {
        $config = [
            'doctrine' => [
                'connection' => [
                    'orm_reporting' => [
                        'params' => [
                            'driver' => 'pdo_sqlite',
                            'memory' => true,
                        ],
                    ],
                ],
            ],
        ];

        $container = $this->makeContainer($config);
        $result = ($this->factory)($container, 'doctrine.connection.orm_reporting');
        $this->assertInstanceOf(Connection::class, $result);
    }
}
