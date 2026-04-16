<?php

declare(strict_types=1);

namespace Maurice2k\MezzioDoctrine\Test\Factory;

use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Mapping\NamingStrategy;
use Doctrine\Persistence\Mapping\Driver\MappingDriverChain;
use InvalidArgumentException;
use Maurice2k\MezzioDoctrine\Factory\ConfigurationFactory;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Container\ContainerInterface;

class ConfigurationFactoryTest extends TestCase
{
    private ConfigurationFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new ConfigurationFactory();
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

    private function minimalDoctrineConfig(array $configOverrides = []): array
    {
        return [
            'doctrine' => [
                'configuration' => [
                    'orm_default' => $configOverrides,
                ],
            ],
        ];
    }

    private function makeDriver(): AttributeDriver
    {
        return new AttributeDriver([]);
    }

    public function testMinimalConfigReturnsConfiguration(): void
    {
        $driver = $this->makeDriver();
        $container = $this->makeContainer(
            config: $this->minimalDoctrineConfig(),
            services: ['doctrine.driver.orm_default' => $driver],
        );

        $result = ($this->factory)($container, 'doctrine.configuration.orm_default');
        $this->assertInstanceOf(Configuration::class, $result);
    }

    public function testDefaultProxySettings(): void
    {
        $driver = $this->makeDriver();
        $container = $this->makeContainer(
            config: $this->minimalDoctrineConfig(),
            services: ['doctrine.driver.orm_default' => $driver],
        );

        $result = ($this->factory)($container, 'doctrine.configuration.orm_default');
        $this->assertSame('data/cache/DoctrineORMProxy', $result->getProxyDir());
        $this->assertSame('DoctrineORMProxy', $result->getProxyNamespace());
    }

    public function testCustomTypesAreRegistered(): void
    {
        $typeName = 'test_custom_type_' . uniqid();
        $driver = $this->makeDriver();
        $container = $this->makeContainer(
            config: $this->minimalDoctrineConfig([
                'types' => [$typeName => \Doctrine\DBAL\Types\StringType::class],
            ]),
            services: ['doctrine.driver.orm_default' => $driver],
        );

        ($this->factory)($container, 'doctrine.configuration.orm_default');
        $this->assertTrue(Type::hasType($typeName));
    }

    public function testExistingTypeIsOverridden(): void
    {
        $typeName = 'test_override_type_' . uniqid();
        Type::addType($typeName, \Doctrine\DBAL\Types\StringType::class);

        $driver = $this->makeDriver();
        $container = $this->makeContainer(
            config: $this->minimalDoctrineConfig([
                'types' => [$typeName => \Doctrine\DBAL\Types\IntegerType::class],
            ]),
            services: ['doctrine.driver.orm_default' => $driver],
        );

        ($this->factory)($container, 'doctrine.configuration.orm_default');
        $this->assertInstanceOf(\Doctrine\DBAL\Types\IntegerType::class, Type::getType($typeName));
    }

    public function testCacheServicesArePulledFromContainer(): void
    {
        $cache = $this->createStub(CacheItemPoolInterface::class);
        $driver = $this->makeDriver();

        $container = $this->makeContainer(
            config: $this->minimalDoctrineConfig([
                'metadata_cache' => 'my_cache',
                'query_cache'    => 'my_cache',
                'result_cache'   => 'my_cache',
                'hydration_cache' => 'my_cache',
            ]),
            services: [
                'doctrine.driver.orm_default' => $driver,
                'doctrine.cache.my_cache'     => $cache,
            ],
        );

        $result = ($this->factory)($container, 'doctrine.configuration.orm_default');
        $this->assertSame($cache, $result->getMetadataCache());
        $this->assertSame($cache, $result->getQueryCache());
        $this->assertSame($cache, $result->getResultCache());
    }

    public function testNamingStrategyIsResolvedFromContainer(): void
    {
        $namingStrategy = $this->createStub(NamingStrategy::class);
        $driver = $this->makeDriver();

        $container = $this->makeContainer(
            config: $this->minimalDoctrineConfig([
                'naming_strategy' => 'my.naming_strategy',
            ]),
            services: [
                'doctrine.driver.orm_default' => $driver,
                'my.naming_strategy'          => $namingStrategy,
            ],
        );

        $result = ($this->factory)($container, 'doctrine.configuration.orm_default');
        $this->assertSame($namingStrategy, $result->getNamingStrategy());
    }

    public function testMissingNamingStrategyThrows(): void
    {
        $driver = $this->makeDriver();
        $container = $this->makeContainer(
            config: $this->minimalDoctrineConfig([
                'naming_strategy' => 'non.existent.strategy',
            ]),
            services: ['doctrine.driver.orm_default' => $driver],
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Naming strategy');

        ($this->factory)($container, 'doctrine.configuration.orm_default');
    }

    public function testFiltersAreRegistered(): void
    {
        $driver = $this->makeDriver();
        $container = $this->makeContainer(
            config: $this->minimalDoctrineConfig([
                'filters' => ['my_filter' => 'App\\Filter\\MyFilter'],
            ]),
            services: ['doctrine.driver.orm_default' => $driver],
        );

        $result = ($this->factory)($container, 'doctrine.configuration.orm_default');
        $this->assertSame('App\\Filter\\MyFilter', $result->getFilterClassName('my_filter'));
    }

    public function testCustomHydrationModesAreRegistered(): void
    {
        $driver = $this->makeDriver();
        $container = $this->makeContainer(
            config: $this->minimalDoctrineConfig([
                'custom_hydration_modes' => ['my_mode' => 'App\\Hydration\\MyHydrator'],
            ]),
            services: ['doctrine.driver.orm_default' => $driver],
        );

        $result = ($this->factory)($container, 'doctrine.configuration.orm_default');
        $this->assertSame('App\\Hydration\\MyHydrator', $result->getCustomHydrationMode('my_mode'));
    }

    public function testSecondLevelCacheRequiresResultCache(): void
    {
        $driver = $this->makeDriver();
        $container = $this->makeContainer(
            config: $this->minimalDoctrineConfig([
                'second_level_cache' => [
                    'enabled' => true,
                ],
            ]),
            services: ['doctrine.driver.orm_default' => $driver],
        );

        // No result cache set, so SLC init should throw
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Second Level Cache requires Result Cache');

        ($this->factory)($container, 'doctrine.configuration.orm_default');
    }

    public function testSecondLevelCacheIsConfiguredWhenEnabledWithResultCache(): void
    {
        $cache = $this->createStub(CacheItemPoolInterface::class);
        $driver = $this->makeDriver();

        $container = $this->makeContainer(
            config: $this->minimalDoctrineConfig([
                'result_cache' => 'my_cache',
                'second_level_cache' => [
                    'enabled' => true,
                    'default_lifetime' => 7200,
                    'default_lock_lifetime' => 120,
                    'file_lock_region_directory' => sys_get_temp_dir(),
                    'regions' => [],
                ],
            ]),
            services: [
                'doctrine.driver.orm_default' => $driver,
                'doctrine.cache.my_cache'     => $cache,
            ],
        );

        $result = ($this->factory)($container, 'doctrine.configuration.orm_default');
        $this->assertTrue($result->isSecondLevelCacheEnabled());
    }

    public function testDriverIsSetOnConfiguration(): void
    {
        $driver = new MappingDriverChain();
        $container = $this->makeContainer(
            config: $this->minimalDoctrineConfig(['driver' => 'custom_driver']),
            services: ['doctrine.driver.custom_driver' => $driver],
        );

        $result = ($this->factory)($container, 'doctrine.configuration.orm_default');
        $this->assertSame($driver, $result->getMetadataDriverImpl());
    }
}
