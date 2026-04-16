<?php

declare(strict_types=1);

namespace Maurice2k\MezzioDoctrine\Test\Factory;

use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\Persistence\Mapping\Driver\MappingDriver;
use Doctrine\Persistence\Mapping\Driver\MappingDriverChain;
use InvalidArgumentException;
use Maurice2k\MezzioDoctrine\Factory\DriverFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

class DriverFactoryTest extends TestCase
{
    private DriverFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new DriverFactory();
    }

    private function makeContainer(array $config): ContainerInterface
    {
        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')
            ->willReturnCallback(function (string $id) use ($config): mixed {
                if ($id === 'config') {
                    return $config;
                }
                throw new \RuntimeException("Service not found: $id");
            });
        return $container;
    }

    public function testDefaultConfigReturnsMappingDriverChain(): void
    {
        $container = $this->makeContainer([
            'doctrine' => ['driver' => ['orm_default' => []]],
        ]);

        $result = ($this->factory)($container, 'doctrine.driver.orm_default');
        $this->assertInstanceOf(MappingDriverChain::class, $result);
    }

    public function testAttributeDriverWithPaths(): void
    {
        $container = $this->makeContainer([
            'doctrine' => [
                'driver' => [
                    'orm_default' => [
                        'class' => AttributeDriver::class,
                        'paths' => [__DIR__],
                    ],
                ],
            ],
        ]);

        $result = ($this->factory)($container, 'doctrine.driver.orm_default');
        $this->assertInstanceOf(AttributeDriver::class, $result);
    }

    public function testMissingClassKeyThrows(): void
    {
        $container = $this->makeContainer([
            'doctrine' => [
                'driver' => [
                    'orm_default' => [
                        'class' => null,
                        'paths' => [],
                    ],
                ],
            ],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Drivers must specify a class');

        ($this->factory)($container, 'doctrine.driver.orm_default');
    }

    public function testNonExistentClassThrows(): void
    {
        $container = $this->makeContainer([
            'doctrine' => [
                'driver' => [
                    'orm_default' => [
                        'class' => 'NonExistent\\DriverClass',
                        'paths' => [],
                    ],
                ],
            ],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('could not be found');

        ($this->factory)($container, 'doctrine.driver.orm_default');
    }

    public function testChainDriverWithNestedSubDrivers(): void
    {
        $container = $this->makeContainer([
            'doctrine' => [
                'driver' => [
                    'orm_default' => [
                        'class' => MappingDriverChain::class,
                        'paths' => [],
                        'drivers' => [
                            'App\\Entity' => [
                                'class' => AttributeDriver::class,
                                'paths' => [__DIR__],
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $result = ($this->factory)($container, 'doctrine.driver.orm_default');
        $this->assertInstanceOf(MappingDriverChain::class, $result);

        $drivers = $result->getDrivers();
        $this->assertArrayHasKey('App\\Entity', $drivers);
        $this->assertInstanceOf(AttributeDriver::class, $drivers['App\\Entity']);
    }

    public function testReturnsInstanceOfMappingDriver(): void
    {
        $container = $this->makeContainer([
            'doctrine' => [
                'driver' => [
                    'orm_default' => [
                        'class' => AttributeDriver::class,
                        'paths' => [],
                    ],
                ],
            ],
        ]);

        $result = ($this->factory)($container, 'doctrine.driver.orm_default');
        $this->assertInstanceOf(MappingDriver::class, $result);
    }
}
