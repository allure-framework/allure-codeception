<?php

declare(strict_types=1);

namespace Qameta\Allure\Codeception\Internal;

use Closure;
use Codeception\Subscriber\BeforeAfterTest;
use Codeception\Subscriber\Module;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Throwable;

/** @internal */
final class HookListeners
{
    /** @var array<string, list<array{Closure, callable}>> */
    private array $originals = [];

    public function __construct(private EventDispatcher $dispatcher)
    {
    }

    /**
     * Run a fixture around the native hook subscribers, including both class and module
     * hooks for a suite. Symfony orders equal-priority listeners by insertion order.
     *
     * @param callable(): mixed $start
     * @param callable(): mixed $finish
     * @param callable(Throwable): mixed $fail
     */
    public function wrap(string $eventName, callable $start, callable $finish, callable $fail): void
    {
        /** @var list<callable(object, string, EventDispatcher): void> $listeners */
        $listeners = $this->dispatcher->getListeners($eventName);
        $hooks = array_filter($listeners, static fn (callable $listener): bool => is_array($listener)
            && ($listener[0] instanceof Module || $listener[0] instanceof BeforeAfterTest));

        $replacements = [];
        foreach ($hooks as $index => $listener) {
            $before = $index === array_key_first($hooks) ? $start : null;
            $after = $index === array_key_last($hooks) ? $finish : null;
            $wrapper = static function (
                object $event,
                string $name,
                EventDispatcher $dispatcher,
            ) use (
                $listener,
                $before,
                $after,
                $fail,
            ): void {
                if ($before !== null) {
                    $before();
                }
                try {
                    $listener($event, $name, $dispatcher);
                } catch (Throwable $e) {
                    $fail($e);
                    throw $e;
                }
                if ($after !== null) {
                    $after();
                }
            };
            $this->originals[$eventName][] = [$wrapper, $listener];
            $replacements[$index] = $wrapper;
        }
        $this->replace($eventName, $listeners, $replacements);
    }

    public function restore(): void
    {
        foreach ($this->originals as $eventName => $originals) {
            /** @var list<callable> $listeners */
            $listeners = $this->dispatcher->getListeners($eventName);
            $replacements = [];
            foreach ($originals as [$wrapper, $original]) {
                $index = array_search($wrapper, $listeners, true);
                if ($index !== false) {
                    $replacements[$index] = $original;
                }
            }
            $this->replace($eventName, $listeners, $replacements);
        }
        $this->originals = [];
    }

    /**
     * Reinsert the tail of each affected priority group to retain its exact order.
     * @param callable[] $listeners
     * @param callable[] $replacements
     */
    private function replace(string $eventName, array $listeners, array $replacements): void
    {
        $changedPriority = null;
        $priorities = [];
        foreach ($listeners as $index => $listener) {
            $priority = $this->dispatcher->getListenerPriority($eventName, $listener);
            if ($priority !== null && (isset($replacements[$index]) || $priority === $changedPriority)) {
                $changedPriority = $priority;
                $priorities[$index] = $priority;
            }
        }
        foreach (array_keys($priorities) as $index) {
            $this->dispatcher->removeListener($eventName, $listeners[$index]);
        }
        foreach ($priorities as $index => $priority) {
            $this->dispatcher->addListener($eventName, $replacements[$index] ?? $listeners[$index], $priority);
        }
    }
}
