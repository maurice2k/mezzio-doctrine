<?php

declare(strict_types=1);

namespace Maurice2k\MezzioDoctrine\Test;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use InvalidArgumentException;
use Maurice2k\MezzioDoctrine\DoctrineServiceFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

class DoctrineServiceFactoryTest extends TestCase
{
    private DoctrineServiceFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new DoctrineServiceFactory();
    }

    /** @return array<string, array{string}> */
    public static function validServiceNamesProvider(): array
    {
        return [
            'entity_manager.orm_default'   => ['doctrine.entity_manager.orm_default'],
            'entity_manager.orm_reporting' => ['doctrine.entity_manager.orm_reporting'],
            'connection.orm_default'        => ['doctrine.connection.orm_default'],
            'configuration.orm_default'     => ['doctrine.configuration.orm_default'],
            'driver.orm_default'            => ['doctrine.driver.orm_default'],
            'event_manager.orm_default'     => ['doctrine.event_manager.orm_default'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function invalidServiceNamesProvider(): array
    {
        return [
            'no_doctrine_prefix'       => ['foo.bar'],
            'unknown_category'         => ['doctrine.unknown_category.orm_default'],
            'missing_key_segment'      => ['doctrine.entity_manager'],
            'cache_not_in_factory_map' => ['doctrine.cache.array'],
            'empty'                    => [''],
        ];
    }

    #[DataProvider('validServiceNamesProvider')]
    public function testCanCreateReturnsTrueForValidNames(string $name): void
    {
        $container = $this->createStub(ContainerInterface::class);
        $this->assertTrue($this->factory->canCreate($container, $name));
    }

    #[DataProvider('invalidServiceNamesProvider')]
    public function testCanCreateReturnsFalseForInvalidNames(string $name): void
    {
        $container = $this->createStub(ContainerInterface::class);
        $this->assertFalse($this->factory->canCreate($container, $name));
    }

    public function testInvokeWithInvalidNameThrows(): void
    {
        $container = $this->createStub(ContainerInterface::class);
        $this->expectException(InvalidArgumentException::class);
        ($this->factory)($container, 'not.valid');
    }

    public function testInvokeWithEntityManagerReturnsEntityManager(): void
    {
        $connection    = $this->createStub(Connection::class);
        $configuration = $this->buildMinimalOrmConfiguration();
        $eventManager  = new EventManager();

        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')
            ->willReturnMap([
                ['config', [
                    'doctrine' => [
                        'entity_manager' => [
                            'orm_default' => [],
                        ],
                    ],
                ]],
                ['doctrine.connection.orm_default', $connection],
                ['doctrine.configuration.orm_default', $configuration],
                ['doctrine.event_manager.orm_default', $eventManager],
            ]);

        $result = ($this->factory)($container, 'doctrine.entity_manager.orm_default');
        $this->assertInstanceOf(EntityManager::class, $result);
    }

    private function buildMinimalOrmConfiguration(): Configuration
    {
        $config = new Configuration();
        $config->setMetadataDriverImpl(
            new \Doctrine\ORM\Mapping\Driver\AttributeDriver([])
        );
        $config->setProxyDir(sys_get_temp_dir());
        $config->setProxyNamespace('DoctrineProxies');
        return $config;
    }
}
