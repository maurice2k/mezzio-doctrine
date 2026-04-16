<?php

declare(strict_types=1);

namespace Maurice2k\MezzioDoctrine\Test\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Laminas\ServiceManager\ServiceManager;
use Maurice2k\MezzioDoctrine\ConfigProvider;
use PHPUnit\Framework\TestCase;

/**
 * Integration tests using a real Laminas ServiceManager wired with ConfigProvider.
 * Uses SQLite in-memory so no external database is needed.
 */
class DoctrineServiceResolutionTest extends TestCase
{
    private ServiceManager $container;

    protected function setUp(): void
    {
        $configProvider = new ConfigProvider();
        $dependencies   = $configProvider()['dependencies'];

        $this->container = new ServiceManager($dependencies);

        $this->container->setService('config', $this->buildConfig());
    }

    private function buildConfig(): array
    {
        return [
            'doctrine' => [
                'driver' => [
                    'orm_default' => [
                        'class' => AttributeDriver::class,
                        'paths' => [],
                    ],
                    'orm_reporting' => [
                        'class' => AttributeDriver::class,
                        'paths' => [],
                    ],
                ],
                'connection' => [
                    'orm_default' => [
                        'params' => ['driver' => 'pdo_sqlite', 'memory' => true],
                    ],
                    'orm_reporting' => [
                        'params' => ['driver' => 'pdo_sqlite', 'memory' => true],
                    ],
                ],
                'configuration' => [
                    'orm_default'   => [],
                    'orm_reporting' => [],
                ],
                'event_manager' => [
                    'orm_default'   => [],
                    'orm_reporting' => [],
                ],
                'entity_manager' => [
                    'orm_default'   => [],
                    'orm_reporting' => [],
                ],
            ],
        ];
    }

    public function testGetOrmDefaultEntityManager(): void
    {
        $em = $this->container->get('doctrine.entity_manager.orm_default');
        $this->assertInstanceOf(EntityManager::class, $em);
    }

    public function testGetOrmReportingEntityManager(): void
    {
        $em = $this->container->get('doctrine.entity_manager.orm_reporting');
        $this->assertInstanceOf(EntityManager::class, $em);
    }

    public function testOrmDefaultAndOrmReportingAreDistinctInstances(): void
    {
        $emDefault   = $this->container->get('doctrine.entity_manager.orm_default');
        $emReporting = $this->container->get('doctrine.entity_manager.orm_reporting');
        $this->assertNotSame($emDefault, $emReporting);
    }

    public function testEntityManagerAliasResolvesToOrmDefault(): void
    {
        $emAlias   = $this->container->get(EntityManager::class);
        $emDefault = $this->container->get('doctrine.entity_manager.orm_default');
        $this->assertSame($emDefault, $emAlias);
    }

    public function testEntityManagerInterfaceAliasResolvesToOrmDefault(): void
    {
        $emAlias   = $this->container->get(EntityManagerInterface::class);
        $emDefault = $this->container->get('doctrine.entity_manager.orm_default');
        $this->assertSame($emDefault, $emAlias);
    }

    public function testConnectionAliasResolvesToOrmDefault(): void
    {
        $connAlias   = $this->container->get(Connection::class);
        $connDefault = $this->container->get('doctrine.connection.orm_default');
        $this->assertSame($connDefault, $connAlias);
    }

    public function testSubServicesAreResolvedCorrectly(): void
    {
        $this->assertInstanceOf(
            Connection::class,
            $this->container->get('doctrine.connection.orm_default')
        );
        $this->assertInstanceOf(
            \Doctrine\ORM\Configuration::class,
            $this->container->get('doctrine.configuration.orm_default')
        );
        $this->assertInstanceOf(
            \Doctrine\Common\EventManager::class,
            $this->container->get('doctrine.event_manager.orm_default')
        );
        $this->assertInstanceOf(
            \Doctrine\Persistence\Mapping\Driver\MappingDriver::class,
            $this->container->get('doctrine.driver.orm_default')
        );
    }

    public function testOrmReportingEntityManagerUsesItsOwnConnection(): void
    {
        $emReporting   = $this->container->get('doctrine.entity_manager.orm_reporting');
        $connReporting = $this->container->get('doctrine.connection.orm_reporting');

        $this->assertInstanceOf(EntityManager::class, $emReporting);
        $this->assertSame($connReporting, $emReporting->getConnection());
    }

    public function testServiceManagerCachesInstances(): void
    {
        $em1 = $this->container->get('doctrine.entity_manager.orm_default');
        $em2 = $this->container->get('doctrine.entity_manager.orm_default');
        $this->assertSame($em1, $em2);
    }
}
