<?php

declare(strict_types=1);

namespace Maurice2k\MezzioDoctrine\Factory;

use Maurice2k\MezzioDoctrine\Factory\Dto\ServiceName;
use Psr\Container\ContainerInterface;
use RuntimeException;

use function array_replace_recursive;
use function is_array;
use function preg_match;
use function preg_replace;
use function sprintf;
use function str_contains;
use function str_ends_with;
use function strrpos;
use function strtolower;
use function substr;

abstract class AbstractFactory
{
    /**
     * Returns the default configuration values for the specific factory.
     * To be implemented by child classes.
     *
     * @return array<string, mixed>
     */
    abstract protected function getDefaultConfig(ServiceName $serviceName): array;

    /**
     * Returns the configuration for the specific doctrine class using the given
     * category and requestedName (if no requestedName is provided, the class name is used).
     *
     * Category (representing the doctrine component) is used to check if the given
     * requestedName is valid for the category.
     *
     * Examples:
     *
     * | category      | requestedName                     | result                            |
     * |---------------|-----------------------------------|-----------------------------------|
     * | connection    | doctrine.connection.orm_second    | config for connection.orm_second  |
     * | connection    | ConnectionFactory                 | config for connection.orm_default |
     * | event_manager | ConnectionFactory                 | Exception; category mismatch      |
     * |---------------|-----------------------------------|-----------------------------------|
     *
     * @return array<string, mixed>
     */
    protected function getConfig(
        ContainerInterface $container,
        string $category,
        ServiceName $serviceName
    ): array {
        $doctrineConfig = $this->getDoctrineConfig($container);
        $category = $this->normalizeCategory($category);
        $categoryConfig = $doctrineConfig[$serviceName->category] ?? [];

        // check for category mismatch
        if ($serviceName->category !== $category) {
            throw new RuntimeException("Category mismatch: expected '{$category}', got '{$serviceName->category}'");
        }

        return array_replace_recursive(
            $this->getDefaultConfig($serviceName),
            $categoryConfig[$serviceName->key] ?? []
        );
    }

    protected function resolveServiceName(?string $requestedName = null): ServiceName
    {
        if (! empty($requestedName)) {
            if (preg_match('/^doctrine\.(?<category>[^.]+)\.(?<name>[^.]+)$/', $requestedName, $matches)) {
                // requestedName is a doctrine service name in the format doctrine.<category>.<name>
                return new ServiceName($matches['category'], $matches['name']);
            }

            return new ServiceName($this->normalizeClassName($requestedName));
        } else {
            // requestedName is empty; we use the class name of the factory
            $requestedName = $this->normalizeClassName(static::class);

            // strip the factory suffix, if any
            if (str_ends_with($requestedName, '_factory')) {
                $requestedName = substr($requestedName, 0, -8);
            }

            return new ServiceName($requestedName);
        }
    }

    protected function normalizeCategory(string $category): string
    {
        if (str_contains($category, '\\')) {
            $category = substr($category, strrpos($category, '\\') + 1);
            $category = (string)preg_replace('/(?<!^)[A-Z]/', '_$0', $category);
        }
        return strtolower($category);
    }

    /**
     * @return array<string, array<string, array<string, mixed>>>
     */
    private function getDoctrineConfig(ContainerInterface $container): array
    {
        $config = $container->get('config');

        if (! is_array($config)) {
            throw new RuntimeException('Application config must be an array');
        }

        $doctrineConfig = $config['doctrine'] ?? null;
        if (! is_array($doctrineConfig)) {
            throw new RuntimeException('No doctrine configuration found');
        }

        $normalizedDoctrineConfig = [];

        foreach ($doctrineConfig as $categoryName => $categoryConfig) {
            if (! is_string($categoryName) || ! is_array($categoryConfig)) {
                throw new RuntimeException('Doctrine configuration must be a map of category names to service config arrays');
            }

            $normalizedCategoryConfig = [];
            foreach ($categoryConfig as $serviceName => $serviceConfig) {
                if (! is_string($serviceName) || ! is_array($serviceConfig)) {
                    throw new RuntimeException(
                        sprintf(
                            'Doctrine category "%s" must map service names to config arrays',
                            $categoryName
                        )
                    );
                }

                $normalizedCategoryConfig[$serviceName] = $serviceConfig;
            }

            $normalizedDoctrineConfig[$categoryName] = $normalizedCategoryConfig;
        }

        return $normalizedDoctrineConfig;
    }

    private function normalizeClassName(string $className): string
    {
        $separatorPosition = strrpos($className, '\\');
        if ($separatorPosition !== false) {
            $className = substr($className, $separatorPosition + 1);
        }

        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $className));
    }
}
