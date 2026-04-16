<?php

declare(strict_types=1);

namespace Maurice2k\MezzioDoctrine\Factory;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Maurice2k\MezzioDoctrine\Factory\Dto\ServiceName;
use Psr\Container\ContainerInterface;

use function sprintf;

/**
 * @phpstan-type EntityManagerConfig array{
 *     connection: string,
 *     configuration: string,
 *     event_manager: string
 * }
 */
class EntityManagerFactory extends AbstractFactory
{
    /**
     * @inheritDoc
     */
    protected function getDefaultConfig(ServiceName $serviceName): array
    {
        return [
            'connection' => $serviceName->key,
            'configuration' => $serviceName->key,
            'event_manager' => $serviceName->key,
        ];
    }

    /**
     * @param array<string, mixed>|null $options
     */
    public function __invoke(
        ContainerInterface $container,
        ?string $requestedName = null,
        ?array $options = null
    ): EntityManager {
        $serviceName = $this->resolveServiceName($requestedName);
        /** @var EntityManagerConfig $config */
        $config = $this->getConfig($container, EntityManager::class, $serviceName);

        $connection = $this->getConnection(
            $container,
            ServiceName::getWithCategoryAndKey('connection', $config['connection'])
        );
        $configuration = $this->getConfiguration(
            $container,
            ServiceName::getWithCategoryAndKey('configuration', $config['configuration'])
        );
        $eventManager = $this->getEventManager(
            $container,
            ServiceName::getWithCategoryAndKey('event_manager', $config['event_manager'])
        );

        return new EntityManager($connection, $configuration, $eventManager);
    }

    private function getConnection(ContainerInterface $container, string $serviceName): Connection
    {
        $connection = $container->get($serviceName);
        if (! $connection instanceof Connection) {
            throw new \InvalidArgumentException(sprintf(
                'Entity manager connection "%s" must be an instance of "%s"',
                $serviceName,
                Connection::class
            ));
        }

        return $connection;
    }

    private function getConfiguration(ContainerInterface $container, string $serviceName): Configuration
    {
        $configuration = $container->get($serviceName);
        if (! $configuration instanceof Configuration) {
            throw new \InvalidArgumentException(sprintf(
                'Entity manager configuration "%s" must be an instance of "%s"',
                $serviceName,
                Configuration::class
            ));
        }

        return $configuration;
    }

    private function getEventManager(ContainerInterface $container, string $serviceName): EventManager
    {
        $eventManager = $container->get($serviceName);
        if (! $eventManager instanceof EventManager) {
            throw new \InvalidArgumentException(sprintf(
                'Entity manager event manager "%s" must be an instance of "%s"',
                $serviceName,
                EventManager::class
            ));
        }

        return $eventManager;
    }
}
