<?php

declare(strict_types=1);

namespace Maurice2k\MezzioDoctrine\Factory;

use Doctrine\Common\EventManager;
use Doctrine\Common\EventSubscriber;
use InvalidArgumentException;
use Maurice2k\MezzioDoctrine\Factory\Dto\ServiceName;
use Psr\Container\ContainerInterface;

use function is_array;
use function is_object;
use function is_string;
use function sprintf;

/**
 * @phpstan-type ListenerConfig array{listener: string, events: list<string>}
 * @phpstan-type EventManagerConfig array{subscribers: list<string>, listeners: list<ListenerConfig>}
 */
class EventManagerFactory extends AbstractFactory
{
    /**
     * @return EventManagerConfig
     *
     * @inheritDoc
     */
    protected function getDefaultConfig(ServiceName $serviceName): array
    {
        return [
            'subscribers' => [],
            'listeners' => [],
        ];
    }

    /**
     * @param string $requestedName
     * @param array<string,mixed>|null $options
     */
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null): EventManager
    {
        $serviceName = $this->resolveServiceName($requestedName);
        $config = $this->normalizeConfig(
            $this->getConfig($container, 'event_manager', $serviceName)
        );

        $eventManager = new EventManager();

        foreach ($config['subscribers'] as $subscriber) {
            if (! $container->has($subscriber)) {
                throw new InvalidArgumentException(sprintf('Subscriber "%s" not found', $subscriber));
            }

            $subscriberInstance = $container->get($subscriber);

            if (! $subscriberInstance instanceof EventSubscriber) {
                throw new InvalidArgumentException(sprintf(
                    'Subscriber "%s" must implement "%s"',
                    $subscriber,
                    EventSubscriber::class
                ));
            }

            $eventManager->addEventSubscriber($subscriberInstance);
        }

        foreach ($config['listeners'] as $listener) {
            if (! $container->has($listener['listener'])) {
                throw new InvalidArgumentException(sprintf('Listeners "%s" not found', $listener['listener']));
            }

            $listenerInstance = $container->get($listener['listener']);

            if (! is_object($listenerInstance)) {
                throw new InvalidArgumentException(sprintf(
                    'Listener "%s" must resolve to an object',
                    $listener['listener']
                ));
            }

            $eventManager->addEventListener($listener['events'], $listenerInstance);
        }

        return $eventManager;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return EventManagerConfig
     */
    private function normalizeConfig(array $config): array
    {
        $subscribersConfig = $config['subscribers'] ?? [];
        if (! is_array($subscribersConfig)) {
            throw new InvalidArgumentException('Event manager subscribers must be configured as a list of service ids.');
        }

        $subscribers = [];
        foreach ($subscribersConfig as $subscriber) {
            if (! is_string($subscriber)) {
                throw new InvalidArgumentException('Event manager subscribers must be configured as strings.');
            }

            $subscribers[] = $subscriber;
        }

        $listenersConfig = $config['listeners'] ?? [];
        if (! is_array($listenersConfig)) {
            throw new InvalidArgumentException('Event manager listeners must be configured as a list of listener definitions.');
        }

        $listeners = [];
        foreach ($listenersConfig as $listener) {
            if (! is_array($listener)) {
                throw new InvalidArgumentException('Each event manager listener must be configured as an array.');
            }

            $listenerId = $listener['listener'] ?? null;
            if (! is_string($listenerId)) {
                throw new InvalidArgumentException('Each event manager listener must define a string "listener" key.');
            }

            $events = $listener['events'] ?? null;
            if (! is_array($events)) {
                throw new InvalidArgumentException(sprintf(
                    'Event manager listener "%s" must define "events" as a list of event names.',
                    $listenerId
                ));
            }

            $normalizedEvents = [];
            foreach ($events as $event) {
                if (! is_string($event)) {
                    throw new InvalidArgumentException(sprintf(
                        'Event manager listener "%s" must define event names as strings.',
                        $listenerId
                    ));
                }

                $normalizedEvents[] = $event;
            }

            $listeners[] = [
                'listener' => $listenerId,
                'events' => $normalizedEvents,
            ];
        }

        return [
            'subscribers' => $subscribers,
            'listeners' => $listeners,
        ];
    }
}
