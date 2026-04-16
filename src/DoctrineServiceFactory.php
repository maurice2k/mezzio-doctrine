<?php

declare(strict_types=1);

namespace Maurice2k\MezzioDoctrine;

use InvalidArgumentException;
use Laminas\ServiceManager\Factory\AbstractFactoryInterface;
use Maurice2k\MezzioDoctrine\Factory\ConfigurationFactory;
use Maurice2k\MezzioDoctrine\Factory\ConnectionFactory;
use Maurice2k\MezzioDoctrine\Factory\DriverFactory;
use Maurice2k\MezzioDoctrine\Factory\EntityManagerFactory;
use Maurice2k\MezzioDoctrine\Factory\EventManagerFactory;
use Psr\Container\ContainerInterface;

use function preg_match;
use function sprintf;

/**
 * Abstract factory that routes doctrine.<category>.<key> service requests to the appropriate factory
 */
class DoctrineServiceFactory implements AbstractFactoryInterface
{
    private const FACTORY_MAP = [
        'configuration' => ConfigurationFactory::class,
        'connection' => ConnectionFactory::class,
        'driver' => DriverFactory::class,
        'entity_manager' => EntityManagerFactory::class,
        'event_manager' => EventManagerFactory::class,
    ];

    /**
     * @param string $requestedName
     */
    public function canCreate(ContainerInterface $container, $requestedName): bool
    {
        if (! preg_match('/^doctrine\.(?<category>[^.]+)\.(?<key>[^.]+)$/', $requestedName, $matches)) {
            return false;
        }

        return isset(self::FACTORY_MAP[$matches['category']]);
    }

    /**
     * @param string $requestedName
     * @param array<string, mixed>|null $options
     */
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null): mixed
    {
        if (! preg_match('/^doctrine\.(?<category>[^.]+)\.(?<key>[^.]+)$/', $requestedName, $matches)) {
            throw new InvalidArgumentException(
                sprintf('Invalid service name: %s. Expected format: doctrine.<category>.<key>', $requestedName)
            );
        }

        $factoryClass = self::FACTORY_MAP[$matches['category']];
        $factory = new $factoryClass();

        return $factory($container, $requestedName, $options);
    }
}
