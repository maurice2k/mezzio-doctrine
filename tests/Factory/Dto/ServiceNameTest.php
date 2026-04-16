<?php

declare(strict_types=1);

namespace Maurice2k\MezzioDoctrine\Test\Factory\Dto;

use InvalidArgumentException;
use Maurice2k\MezzioDoctrine\Factory\Dto\ServiceName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ServiceNameTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function validCategoriesProvider(): array
    {
        return [
            'connection'    => ['connection'],
            'configuration' => ['configuration'],
            'driver'        => ['driver'],
            'entity_manager' => ['entity_manager'],
            'cache'         => ['cache'],
            'event_manager' => ['event_manager'],
        ];
    }

    #[DataProvider('validCategoriesProvider')]
    public function testConstructWithValidCategory(string $category): void
    {
        $sn = new ServiceName($category);
        $this->assertSame($category, $sn->category);
    }

    public function testConstructWithInvalidCategoryThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ServiceName('invalid_category');
    }

    public function testDefaultKeyIsOrmDefault(): void
    {
        $sn = new ServiceName('connection');
        $this->assertSame('orm_default', $sn->key);
    }

    public function testCustomKeyIsStored(): void
    {
        $sn = new ServiceName('connection', 'orm_reporting');
        $this->assertSame('orm_reporting', $sn->key);
    }

    public function testGetReturnsFormattedString(): void
    {
        $sn = new ServiceName('connection', 'orm_reporting');
        $this->assertSame('doctrine.connection.orm_reporting', $sn->get());
    }

    public function testGetWithCategorySwapsCategoryKeepsKey(): void
    {
        $sn = new ServiceName('connection', 'orm_reporting');
        $this->assertSame('doctrine.configuration.orm_reporting', $sn->getWithCategory('configuration'));
    }

    public function testGetWithCategoryAndKeyIsStatic(): void
    {
        $this->assertSame(
            'doctrine.entity_manager.orm_default',
            ServiceName::getWithCategoryAndKey('entity_manager', 'orm_default')
        );
    }

    public function testGetWithCategoryAndKeyArbitraryValues(): void
    {
        $this->assertSame(
            'doctrine.cache.my_cache',
            ServiceName::getWithCategoryAndKey('cache', 'my_cache')
        );
    }
}
