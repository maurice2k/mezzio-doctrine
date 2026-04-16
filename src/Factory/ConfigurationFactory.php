<?php

declare(strict_types=1);

namespace Maurice2k\MezzioDoctrine\Factory;

use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\Cache\CacheConfiguration;
use Doctrine\ORM\Cache\DefaultCacheFactory;
use Doctrine\ORM\Cache\RegionsConfiguration;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Mapping\EntityListenerResolver;
use Doctrine\ORM\Mapping\NamingStrategy;
use Doctrine\ORM\Mapping\QuoteStrategy;
use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\Filter\SQLFilter;
use Doctrine\ORM\Repository\RepositoryFactory;
use Doctrine\ORM\Proxy\ProxyFactory;
use Doctrine\ORM\Internal\Hydration\AbstractHydrator;
use Doctrine\Persistence\Mapping\Driver\MappingDriver;
use InvalidArgumentException;
use Maurice2k\MezzioDoctrine\Factory\Dto\ServiceName;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Container\ContainerInterface;

use function array_key_exists;
use function is_string;
use function sprintf;

/**
 * @phpstan-type DoctrineFunctionMap array<string, (callable(string): FunctionNode)|class-string<FunctionNode>>
 * @phpstan-type DoctrineNumericFunctionMap array<string, class-string<FunctionNode>>
 * @phpstan-type DoctrineFilterMap array<string, class-string<SQLFilter>>
 * @phpstan-type DoctrineHydrationModeMap array<string, class-string<AbstractHydrator>>
 * @phpstan-type DoctrineTypeMap array<string, class-string<Type>|Type>
 * @phpstan-type SecondLevelCacheRegionConfig array{lifetime?: int, lock_lifetime?: int}
 * @phpstan-type SecondLevelCacheConfig array{
 *     enabled: bool,
 *     default_lifetime: int,
 *     default_lock_lifetime: int,
 *     file_lock_region_directory: string,
 *     regions: array<string, SecondLevelCacheRegionConfig>
 * }
 * @phpstan-type ConfigurationConfig array{
 *     metadata_cache: string,
 *     query_cache: string,
 *     result_cache: string,
 *     hydration_cache: string,
 *     driver: string,
 *     auto_generate_proxy_classes: 0|1|2|3|4|bool,
 *     proxy_dir: string,
 *     proxy_namespace: string,
 *     entity_namespaces: array<string, string>,
 *     datetime_functions: DoctrineFunctionMap,
 *     string_functions: DoctrineFunctionMap,
 *     numeric_functions: DoctrineNumericFunctionMap,
 *     filters: DoctrineFilterMap,
 *     custom_hydration_modes: DoctrineHydrationModeMap,
 *     types: DoctrineTypeMap,
 *     naming_strategy: NamingStrategy|string|null,
 *     quote_strategy: QuoteStrategy|string|null,
 *     default_repository_class_name: class-string<EntityRepository<object>>|null,
 *     repository_factory: RepositoryFactory|string|null,
 *     class_metadata_factory_name: class-string|null,
 *     entity_listener_resolver: EntityListenerResolver|string|null,
 *     schema_assets_filter: (callable(): mixed)|null,
 *     middlewares: list<string>,
 *     second_level_cache: SecondLevelCacheConfig
 * }
 */
class ConfigurationFactory extends AbstractFactory
{
    /**
     * @inheritDoc
     */
    protected function getDefaultConfig(ServiceName $serviceName): array
    {
        return [
            'metadata_cache' => 'array',
            'query_cache' => 'array',
            'result_cache' => 'array',
            'hydration_cache' => 'array',
            'driver' => $serviceName->key,
            // EVAL mode generates proxies in-memory, avoiding file-based race conditions
            'auto_generate_proxy_classes' => ProxyFactory::AUTOGENERATE_EVAL,
            'proxy_dir' => 'data/cache/DoctrineORMProxy',
            'proxy_namespace' => 'DoctrineORMProxy',
            'entity_namespaces' => [],
            'datetime_functions' => [],
            'string_functions' => [],
            'numeric_functions' => [],
            'filters' => [],
            'custom_hydration_modes' => [],
            'types' => [],
            'naming_strategy' => null,
            'quote_strategy' => null,
            'default_repository_class_name' => null,
            'repository_factory' => null,
            'class_metadata_factory_name' => null,
            'entity_listener_resolver' => null,
            'schema_assets_filter' => null,
            'middlewares' => [],
            'second_level_cache' => [
                'enabled' => false,
                'default_lifetime' => 3600,
                'default_lock_lifetime' => 60,
                'file_lock_region_directory' => 'data/cache/DoctrineORMSecondLevelCache',
                'regions' => [],
            ],
        ];
    }

    public function __invoke(ContainerInterface $container, string $requestedName): Configuration
    {
        $serviceNameParts = $this->resolveServiceName($requestedName);
        /** @var ConfigurationConfig $config */
        $config = $this->getConfig($container, Configuration::class, $serviceNameParts);

        $configuration = new Configuration();

        $configuration->setAutoGenerateProxyClasses($config['auto_generate_proxy_classes']);
        $configuration->setProxyDir($config['proxy_dir']);
        $configuration->setProxyNamespace($config['proxy_namespace']);
        $configuration->setEntityNamespaces($config['entity_namespaces']);
        $configuration->setCustomDatetimeFunctions($config['datetime_functions']);
        $configuration->setCustomStringFunctions($config['string_functions']);
        $configuration->setCustomNumericFunctions($config['numeric_functions']);

        if ($config['class_metadata_factory_name']) {
            $configuration->setClassMetadataFactoryName($config['class_metadata_factory_name']);
        }

        foreach ($config['custom_hydration_modes'] as $name => $modeClass) {
            $configuration->addCustomHydrationMode($name, $modeClass);
        }

        foreach ($config['filters'] as $name => $class) {
            $configuration->addFilter($name, $class);
        }
        $metadataCacheName = ServiceName::getWithCategoryAndKey('cache', $config['metadata_cache']);
        if ($container->has($metadataCacheName)) {
            $configuration->setMetadataCache($this->getCacheItemPool($container, $metadataCacheName));
        }

        $queryCacheName = ServiceName::getWithCategoryAndKey('cache', $config['query_cache']);
        if ($container->has($queryCacheName)) {
            $configuration->setQueryCache($this->getCacheItemPool($container, $queryCacheName));
        }

        $resultCacheName = ServiceName::getWithCategoryAndKey('cache', $config['result_cache']);
        if ($container->has($resultCacheName)) {
            $configuration->setResultCache($this->getCacheItemPool($container, $resultCacheName));
        }

        $hydrationCacheName = ServiceName::getWithCategoryAndKey('cache', $config['hydration_cache']);
        if ($container->has($hydrationCacheName)) {
            $configuration->setHydrationCache($this->getCacheItemPool($container, $hydrationCacheName));
        }

        $configuration->setMetadataDriverImpl($this->getMappingDriver($container,
            ServiceName::getWithCategoryAndKey('driver', $config['driver'])
        ));

        if (!empty($config['naming_strategy'])) {
            $namingStrategy = $config['naming_strategy'];
            if (is_string($namingStrategy)) {
                if (! $container->has($namingStrategy)) {
                    throw new InvalidArgumentException(sprintf('Naming strategy "%s" not found', $namingStrategy));
                }
                $configuration->setNamingStrategy($this->getNamingStrategy($container, $namingStrategy));
            } else {
                $configuration->setNamingStrategy($namingStrategy);
            }
        }

        if (!empty($config['quote_strategy'])) {
            $quoteStrategy = $config['quote_strategy'];
            if (is_string($quoteStrategy)) {
                if (! $container->has($quoteStrategy)) {
                    throw new InvalidArgumentException(sprintf('Quote strategy "%s" not found', $quoteStrategy));
                }
                $configuration->setQuoteStrategy($this->getQuoteStrategy($container, $quoteStrategy));
            } else {
                $configuration->setQuoteStrategy($quoteStrategy);
            }
        }

        if (!empty($config['repository_factory'])) {
            $repositoryFactory = $config['repository_factory'];
            if (is_string($repositoryFactory)) {
                if (! $container->has($repositoryFactory)) {
                    throw new InvalidArgumentException(sprintf(
                        'Repository factory "%s" not found',
                        $repositoryFactory
                    ));
                }
                $configuration->setRepositoryFactory($this->getRepositoryFactory($container, $repositoryFactory));
            } else {
                $configuration->setRepositoryFactory($repositoryFactory);
            }
        }

        if (!empty($config['entity_listener_resolver'])) {
            $entityListenerResolver = $config['entity_listener_resolver'];
            if ($entityListenerResolver instanceof EntityListenerResolver) {
                $configuration->setEntityListenerResolver($entityListenerResolver);
            } else {
                $configuration->setEntityListenerResolver(
                    $this->getEntityListenerResolver($container, $entityListenerResolver)
                );
            }
        }

        if ($config['second_level_cache']['enabled']) {
            $regionsConfig = new RegionsConfiguration(
                $config['second_level_cache']['default_lifetime'],
                $config['second_level_cache']['default_lock_lifetime']
            );

            foreach ($config['second_level_cache']['regions'] as $regionName => $regionConfig) {
                if (array_key_exists('lifetime', $regionConfig)) {
                    $regionsConfig->setLifetime($regionName, $regionConfig['lifetime']);
                }
                if (array_key_exists('lock_lifetime', $regionConfig)) {
                    $regionsConfig->setLockLifetime($regionName, $regionConfig['lock_lifetime']);
                }
            }

            $resultCache = $configuration->getResultCache();
            if ($resultCache === null) {
                throw new InvalidArgumentException('Second Level Cache requires Result Cache to be configured.');
            }

            $cacheFactory = new DefaultCacheFactory($regionsConfig, $resultCache);
            $cacheFactory->setFileLockRegionDirectory($config['second_level_cache']['file_lock_region_directory']);

            $cacheConfiguration = new CacheConfiguration();
            $cacheConfiguration->setCacheFactory($cacheFactory);
            $cacheConfiguration->setRegionsConfiguration($regionsConfig);

            $configuration->setSecondLevelCacheEnabled(true);
            $configuration->setSecondLevelCacheConfiguration($cacheConfiguration);
        }

        if (!empty($config['schema_assets_filter'])) {
            $configuration->setSchemaAssetsFilter($config['schema_assets_filter']);
        }

        if (!empty($config['default_repository_class_name'])) {
            $configuration->setDefaultRepositoryClassName($config['default_repository_class_name']);
        }

        foreach ($config['types'] as $name => $class) {
            if (Type::hasType($name)) {
                Type::overrideType($name, $class);
            } else {
                Type::addType($name, $class);
            }
        }

        if ($config['middlewares'] !== []) {
            $configuration->setMiddlewares($this->getMiddlewares($container, $config['middlewares']));
        }

        return $configuration;
    }

    private function getCacheItemPool(ContainerInterface $container, string $serviceName): CacheItemPoolInterface
    {
        $cache = $container->get($serviceName);
        if (! $cache instanceof CacheItemPoolInterface) {
            throw new InvalidArgumentException(sprintf(
                'Cache service "%s" must implement "%s"',
                $serviceName,
                CacheItemPoolInterface::class
            ));
        }

        return $cache;
    }

    private function getMappingDriver(ContainerInterface $container, string $serviceName): MappingDriver
    {
        $driver = $container->get($serviceName);
        if (! $driver instanceof MappingDriver) {
            throw new InvalidArgumentException(sprintf(
                'Driver service "%s" must implement "%s"',
                $serviceName,
                MappingDriver::class
            ));
        }

        return $driver;
    }

    private function getNamingStrategy(ContainerInterface $container, string $serviceName): NamingStrategy
    {
        $namingStrategy = $container->get($serviceName);
        if (! $namingStrategy instanceof NamingStrategy) {
            throw new InvalidArgumentException(sprintf(
                'Naming strategy "%s" must implement "%s"',
                $serviceName,
                NamingStrategy::class
            ));
        }

        return $namingStrategy;
    }

    private function getQuoteStrategy(ContainerInterface $container, string $serviceName): QuoteStrategy
    {
        $quoteStrategy = $container->get($serviceName);
        if (! $quoteStrategy instanceof QuoteStrategy) {
            throw new InvalidArgumentException(sprintf(
                'Quote strategy "%s" must implement "%s"',
                $serviceName,
                QuoteStrategy::class
            ));
        }

        return $quoteStrategy;
    }

    private function getRepositoryFactory(ContainerInterface $container, string $serviceName): RepositoryFactory
    {
        $repositoryFactory = $container->get($serviceName);
        if (! $repositoryFactory instanceof RepositoryFactory) {
            throw new InvalidArgumentException(sprintf(
                'Repository factory "%s" must implement "%s"',
                $serviceName,
                RepositoryFactory::class
            ));
        }

        return $repositoryFactory;
    }

    private function getEntityListenerResolver(
        ContainerInterface $container,
        string $serviceName
    ): EntityListenerResolver {
        $entityListenerResolver = $container->get($serviceName);
        if (! $entityListenerResolver instanceof EntityListenerResolver) {
            throw new InvalidArgumentException(sprintf(
                'Entity listener resolver "%s" must implement "%s"',
                $serviceName,
                EntityListenerResolver::class
            ));
        }

        return $entityListenerResolver;
    }

    /**
     * @param list<string> $serviceNames
     *
     * @return list<Middleware>
     */
    private function getMiddlewares(ContainerInterface $container, array $serviceNames): array
    {
        $middlewares = [];

        foreach ($serviceNames as $serviceName) {
            $middleware = $container->get($serviceName);
            if (! $middleware instanceof Middleware) {
                throw new InvalidArgumentException(sprintf(
                    'Middleware "%s" must implement "%s"',
                    $serviceName,
                    Middleware::class
                ));
            }

            $middlewares[] = $middleware;
        }

        return $middlewares;
    }
}
