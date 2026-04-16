<?php

declare(strict_types=1);

namespace Maurice2k\MezzioDoctrine\Factory;

use Doctrine\Persistence\Mapping\Driver\DefaultFileLocator;
use Doctrine\Persistence\Mapping\Driver\FileDriver;
use Doctrine\Persistence\Mapping\Driver\MappingDriver;
use Doctrine\Persistence\Mapping\Driver\MappingDriverChain;
use InvalidArgumentException;
use Laminas\Stdlib\ArrayUtils;
use Maurice2k\MezzioDoctrine\Factory\Dto\ServiceName;
use Psr\Container\ContainerInterface;

use function class_exists;
use function is_array;
use function is_string;
use function sprintf;

/**
 * @phpstan-type DriverConfig array{
 *     class: string,
 *     paths: list<string>,
 *     cache: string,
 *     extension: string|null,
 *     drivers: array<string, array<string, mixed>>
 * }
 */
class DriverFactory extends AbstractFactory
{
    /**
     * Creates a mapping driver based on the provided configuration
     *
     * @param array<string, mixed> $config
     */
    protected function createMappingDriver(array $config, ContainerInterface $container): MappingDriver
    {
        $config = $this->normalizeDriverConfig($config);
        $class = $config['class'];

        if (! class_exists($class)) {
            throw new InvalidArgumentException(sprintf('Driver with type "%s" could not be found', $class));
        }

        $driver = new $class($config['paths']);
        if (! $driver instanceof MappingDriver) {
            throw new InvalidArgumentException(sprintf(
                'Driver with type "%s" must implement "%s"',
                $class,
                MappingDriver::class
            ));
        }

        if (isset($config['extension']) && $config['extension'] && $driver instanceof FileDriver) {
            $locator = $driver->getLocator();
            if ($locator::class !== DefaultFileLocator::class) {
                throw new InvalidArgumentException(sprintf(
                    'Discovered file locator for driver of type "%s" is an instance of "%s". This factory '
                    . 'supports only the DefaultFileLocator when an extension is set for the file locator',
                    $driver::class,
                    $locator::class
                ));
            }
            $driver->setLocator(new DefaultFileLocator($locator->getPaths(), $config['extension']));
        }

        // Extra post-create options for DriverChain
        if ($driver instanceof MappingDriverChain && $config['drivers'] !== []) {
            foreach ($config['drivers'] as $namespace => $driverConfig) {
                $driverConfig = ArrayUtils::merge($this->getDefaultConfig($this->resolveServiceName()), $driverConfig);
                $driver->addDriver($this->createMappingDriver($driverConfig, $container), $namespace);
            }
        }

        return $driver;
    }

    /**
     * @inheritDoc
     */
    protected function getDefaultConfig(ServiceName $serviceName): array
    {
        return [
            'class' => MappingDriverChain::class,
            'paths' => [],
            'cache' => 'array',
            'extension' => null,
            'drivers' => [],
        ];
    }

    /**
     * @param array<string, mixed>|null $options
     */
    public function __invoke(
        ContainerInterface $container,
        ?string $requestedName = null,
        ?array $options = null
    ): MappingDriver {
        $serviceName = $this->resolveServiceName($requestedName);
        $config = $this->getConfig($container, 'driver', $serviceName);

        return $this->createMappingDriver($config, $container);
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return DriverConfig
     */
    private function normalizeDriverConfig(array $config): array
    {
        $class = $config['class'] ?? null;
        if (! is_string($class) || $class === '') {
            throw new InvalidArgumentException('Drivers must specify a class');
        }

        $paths = $config['paths'] ?? [];
        if (! is_array($paths)) {
            throw new InvalidArgumentException(sprintf(
                'Driver "%s" must define "paths" as a list of strings',
                $class
            ));
        }

        $normalizedPaths = [];
        foreach ($paths as $path) {
            if (! is_string($path)) {
                throw new InvalidArgumentException(sprintf(
                    'Driver "%s" must define "paths" as a list of strings',
                    $class
                ));
            }

            $normalizedPaths[] = $path;
        }

        $extension = $config['extension'] ?? null;
        if ($extension !== null && ! is_string($extension)) {
            throw new InvalidArgumentException(sprintf(
                'Driver "%s" must define "extension" as a string or null',
                $class
            ));
        }

        $drivers = $config['drivers'] ?? [];
        if (! is_array($drivers)) {
            throw new InvalidArgumentException(sprintf(
                'Driver "%s" must define "drivers" as a keyed array',
                $class
            ));
        }

        $normalizedDrivers = [];
        foreach ($drivers as $namespace => $driverConfig) {
            if (! is_string($namespace) || ! is_array($driverConfig)) {
                throw new InvalidArgumentException(sprintf(
                    'Driver "%s" must define nested drivers as namespace => config array',
                    $class
                ));
            }

            $normalizedDrivers[$namespace] = $driverConfig;
        }

        $cache = $config['cache'] ?? 'array';
        if (! is_string($cache)) {
            throw new InvalidArgumentException(sprintf(
                'Driver "%s" must define "cache" as a string',
                $class
            ));
        }

        return [
            'class' => $class,
            'paths' => $normalizedPaths,
            'cache' => $cache,
            'extension' => $extension,
            'drivers' => $normalizedDrivers,
        ];
    }
}
