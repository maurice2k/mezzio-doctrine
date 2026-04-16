<?php

declare(strict_types=1);

namespace Maurice2k\MezzioDoctrine\Test;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Maurice2k\MezzioDoctrine\ConfigProvider;
use Maurice2k\MezzioDoctrine\DoctrineServiceFactory;
use PHPUnit\Framework\TestCase;

class ConfigProviderTest extends TestCase
{
    private ConfigProvider $provider;

    protected function setUp(): void
    {
        $this->provider = new ConfigProvider();
    }

    public function testInvokeReturnsArrayWithDependencies(): void
    {
        $config = ($this->provider)();
        $this->assertArrayHasKey('dependencies', $config);
    }

    public function testDependenciesHasAliases(): void
    {
        $config = ($this->provider)();
        $this->assertArrayHasKey('aliases', $config['dependencies']);
    }

    public function testDependenciesHasAbstractFactories(): void
    {
        $config = ($this->provider)();
        $this->assertArrayHasKey('abstract_factories', $config['dependencies']);
    }

    public function testEntityManagerAliasPointsToOrmDefault(): void
    {
        $config = ($this->provider)();
        $this->assertSame(
            'doctrine.entity_manager.orm_default',
            $config['dependencies']['aliases'][EntityManager::class]
        );
    }

    public function testEntityManagerInterfaceAliasPointsToOrmDefault(): void
    {
        $config = ($this->provider)();
        $this->assertSame(
            'doctrine.entity_manager.orm_default',
            $config['dependencies']['aliases'][EntityManagerInterface::class]
        );
    }

    public function testConnectionAliasPointsToOrmDefault(): void
    {
        $config = ($this->provider)();
        $this->assertSame(
            'doctrine.connection.orm_default',
            $config['dependencies']['aliases'][Connection::class]
        );
    }

    public function testDoctrineServiceFactoryIsRegisteredAsAbstractFactory(): void
    {
        $config = ($this->provider)();
        $this->assertContains(
            DoctrineServiceFactory::class,
            $config['dependencies']['abstract_factories']
        );
    }
}
