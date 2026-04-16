<?php

declare(strict_types=1);

namespace Maurice2k\MezzioDoctrine\Factory\Dto;

use InvalidArgumentException;

use function in_array;
use function sprintf;

class ServiceName
{
    public const DEFAULT_KEY = 'orm_default';
    protected const VALID_CATEGORIES = [
        'connection',
        'configuration',
        'driver',
        'entity_manager',
        'cache',
        'event_manager',
    ];

    public function __construct(
        public string $category,
        public string $key = self::DEFAULT_KEY
    ) {
        if (! in_array($category, self::VALID_CATEGORIES, true)) {
            throw new InvalidArgumentException("Invalid category '{$this->category}'");
        }
    }

    public function get(): string
    {
        return sprintf('doctrine.%s.%s', $this->category, $this->key);
    }

    public function getWithCategory(string $category): string
    {
        return sprintf('doctrine.%s.%s', $category, $this->key);
    }

    public static function getWithCategoryAndKey(string $category, string $key): string
    {
        return sprintf('doctrine.%s.%s', $category, $key);
    }
}
