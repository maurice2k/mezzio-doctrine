<?php

declare(strict_types=1);

namespace Maurice2k\MezzioDoctrine\Test\Factory;

use Doctrine\Common\EventManager;
use InvalidArgumentException;
use Maurice2k\MezzioDoctrine\Factory\EventManagerFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

class EventManagerFactoryTest extends TestCase
{
    private EventManagerFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new EventManagerFactory();
    }

    private function makeContainer(array $config, array $services = []): ContainerInterface
    {
        $container = $this->createStub(ContainerInterface::class);

        $container->method('get')
            ->willReturnCallback(function (string $id) use ($config, $services): mixed {
                if ($id === 'config') {
                    return $config;
                }
                if (isset($services[$id])) {
                    return $services[$id];
                }
                throw new \RuntimeException("Service not found: $id");
            });

        $container->method('has')
            ->willReturnCallback(fn(string $id) => isset($services[$id]));

        return $container;
    }

    public function testEmptyConfigReturnsEventManager(): void
    {
        $container = $this->makeContainer([
            'doctrine' => ['event_manager' => ['orm_default' => []]],
        ]);

        $result = ($this->factory)($container, 'doctrine.event_manager.orm_default');
        $this->assertInstanceOf(EventManager::class, $result);
    }

    public function testSubscribersAreAdded(): void
    {
        $subscriber = new class implements \Doctrine\Common\EventSubscriber {
            public function getSubscribedEvents(): array
            {
                return [];
            }
        };

        $container = $this->makeContainer(
            config: [
                'doctrine' => [
                    'event_manager' => [
                        'orm_default' => [
                            'subscribers' => ['my.subscriber'],
                        ],
                    ],
                ],
            ],
            services: ['my.subscriber' => $subscriber],
        );

        $result = ($this->factory)($container, 'doctrine.event_manager.orm_default');
        $this->assertInstanceOf(EventManager::class, $result);
    }

    public function testMissingSubscriberThrows(): void
    {
        $container = $this->makeContainer(
            config: [
                'doctrine' => [
                    'event_manager' => [
                        'orm_default' => [
                            'subscribers' => ['missing.subscriber'],
                        ],
                    ],
                ],
            ],
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('missing.subscriber');

        ($this->factory)($container, 'doctrine.event_manager.orm_default');
    }

    public function testListenersAreAdded(): void
    {
        $listener = new class {};

        $container = $this->makeContainer(
            config: [
                'doctrine' => [
                    'event_manager' => [
                        'orm_default' => [
                            'listeners' => [
                                ['listener' => 'my.listener', 'events' => ['postLoad']],
                            ],
                        ],
                    ],
                ],
            ],
            services: ['my.listener' => $listener],
        );

        $result = ($this->factory)($container, 'doctrine.event_manager.orm_default');
        $this->assertInstanceOf(EventManager::class, $result);
    }

    public function testMissingListenerThrows(): void
    {
        $container = $this->makeContainer(
            config: [
                'doctrine' => [
                    'event_manager' => [
                        'orm_default' => [
                            'listeners' => [
                                ['listener' => 'missing.listener', 'events' => ['prePersist']],
                            ],
                        ],
                    ],
                ],
            ],
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('missing.listener');

        ($this->factory)($container, 'doctrine.event_manager.orm_default');
    }
}
