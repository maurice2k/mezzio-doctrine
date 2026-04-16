<?php

declare(strict_types=1);

namespace Maurice2k\MezzioDoctrine\Factory;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Configuration as DbalConfiguration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\DriverManager;
use Maurice2k\MezzioDoctrine\Factory\Dto\ServiceName;
use Psr\Container\ContainerInterface;

use function sprintf;

/**
 * @phpstan-type NestedConnectionParams array{
 *     application_name?: string,
 *     charset?: string,
 *     dbname?: string,
 *     defaultTableOptions?: array<string, mixed>,
 *     driver?: 'ibm_db2'|'mysqli'|'oci8'|'pdo_mysql'|'pdo_oci'|'pdo_pgsql'|'pdo_sqlite'|'pdo_sqlsrv'|'pgsql'|'sqlite3'|'sqlsrv',
 *     driverClass?: class-string<Driver>,
 *     driverOptions?: array<mixed>,
 *     host?: string,
 *     keepReplica?: bool,
 *     memory?: bool,
 *     password?: string,
 *     path?: string,
 *     persistent?: bool,
 *     port?: int,
 *     serverVersion?: string,
 *     sessionMode?: int,
 *     unix_socket?: string,
 *     user?: string,
 *     wrapperClass?: class-string<Connection>
 * }
 * @phpstan-type ConnectionParams NestedConnectionParams&array{
 *     eventManager?: EventManager,
 *     primary?: NestedConnectionParams,
 *     replicas?: list<NestedConnectionParams>
 * }
 * @phpstan-type ConnectionConfig array{
 *     driverClass: class-string<Driver>|null,
 *     params: ConnectionParams
 * }
 */
class ConnectionFactory extends AbstractFactory
{
    /**
     * @inheritDoc
     */
    protected function getDefaultConfig(ServiceName $serviceName): array
    {
        // Define default connection parameters if any
        // Most parameters are usually required and come from the specific config section
        return [
            'driverClass' => null, // Expecting this from config
            'params' => [], // Expecting host, user, password, dbname, etc. from config
        ];
    }

    public function __invoke(ContainerInterface $container, ?string $requestedName = null): Connection
    {
        $serviceName = $this->resolveServiceName($requestedName);
        /** @var ConnectionConfig $config */
        $config = $this->getConfig($container, Connection::class, $serviceName);

        // The DriverManager requires the 'params' array to be nested under 'params'
        // if other keys like 'driverClass' are present at the top level.
        // However, the configuration structure usually puts 'driverClass' and 'params' siblings.
        // We prepare the params array for DriverManager.
        $params = $config['params'];
        if ($config['driverClass'] !== null) {
            $params['driverClass'] = $config['driverClass'];
        }

        $configurationName = $serviceName->getWithCategory('configuration');
        $configuration = $container->has($configurationName)
            ? $this->getOptionalConfiguration($container, $configurationName)
            : null;

        $eventManagerName = $serviceName->getWithCategory('event_manager');
        $eventManager = $container->has($eventManagerName)
            ? $this->getOptionalEventManager($container, $eventManagerName)
            : null;

        if ($eventManager !== null) {
            $params['eventManager'] = $eventManager;
        }

        return DriverManager::getConnection($params, $configuration);
    }

    private function getOptionalConfiguration(ContainerInterface $container, string $serviceName): DbalConfiguration
    {
        $configuration = $container->get($serviceName);
        if (! $configuration instanceof DbalConfiguration) {
            throw new \InvalidArgumentException(sprintf(
                'Connection configuration "%s" must be an instance of "%s"',
                $serviceName,
                DbalConfiguration::class
            ));
        }

        return $configuration;
    }

    private function getOptionalEventManager(ContainerInterface $container, string $serviceName): EventManager
    {
        $eventManager = $container->get($serviceName);
        if (! $eventManager instanceof EventManager) {
            throw new \InvalidArgumentException(sprintf(
                'Connection event manager "%s" must be an instance of "%s"',
                $serviceName,
                EventManager::class
            ));
        }

        return $eventManager;
    }
}
