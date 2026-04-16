<?php

declare(strict_types=1);

namespace Maurice2k\MezzioDoctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @psalm-type DependencyConfig = array{
 *     factories?: array<class-string, class-string>,
 *     aliases?: array<class-string, string>,
 *     abstract_factories?: array<class-string>,
 * }
 */
class ConfigProvider
{
    /** @return DependencyConfig */
    private function getDependencies(): array
    {
        return [
            'aliases' => [
                EntityManager::class => 'doctrine.entity_manager.orm_default',
                EntityManagerInterface::class => 'doctrine.entity_manager.orm_default',
                Connection::class => 'doctrine.connection.orm_default',
            ],
            'abstract_factories' => [
                DoctrineServiceFactory::class,
            ],
        ];
    }

    /** @return array{dependencies: DependencyConfig} */
    public function __invoke(): array
    {
        return [
            'dependencies' => $this->getDependencies(),
        ];
    }
}
