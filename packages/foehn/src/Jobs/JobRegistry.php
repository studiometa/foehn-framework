<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Jobs;

/**
 * Registry of discovered job handlers and crons.
 *
 * Maps DTO class names to their hook names and groups, allowing the dispatcher to know
 * where to send jobs. Maps the hook of each cron to its class, allowing `JobRunner` to
 * know which class to run.
 */
final class JobRegistry
{
    /**
     * @var array<class-string, array{hook: string, group: string, handlerClass: class-string}>
     */
    private array $handlers = [];

    /**
     * @var array<string, array{className: class-string, group: string}>
     */
    private array $crons = [];

    /**
     * Register a job handler for a DTO class.
     *
     * @param class-string $dtoClass The job DTO class
     * @param class-string $handlerClass The handler class
     */
    public function register(string $dtoClass, string $handlerClass, string $hook, string $group): void
    {
        $this->handlers[$dtoClass] = [
            'hook' => $hook,
            'group' => $group,
            'handlerClass' => $handlerClass,
        ];
    }

    /**
     * Get the registration for a DTO class.
     *
     * @param class-string $dtoClass
     * @return array{hook: string, group: string, handlerClass: class-string}|null
     */
    public function getForDto(string $dtoClass): ?array
    {
        return $this->handlers[$dtoClass] ?? null;
    }

    /**
     * Get all registered handlers.
     *
     * @return array<class-string, array{hook: string, group: string, handlerClass: class-string}>
     */
    public function all(): array
    {
        return $this->handlers;
    }

    /**
     * Check if a handler is registered for a DTO class.
     *
     * @param class-string $dtoClass
     */
    public function has(string $dtoClass): bool
    {
        return array_key_exists($dtoClass, $this->handlers);
    }

    /**
     * Register a cron class for its hook.
     *
     * @param class-string $className
     */
    public function registerCron(string $hook, string $className, string $group): void
    {
        $this->crons[$hook] = ['className' => $className, 'group' => $group];
    }

    /**
     * Get the cron registered for a hook.
     *
     * @return array{className: class-string, group: string}|null
     */
    public function getCron(string $hook): ?array
    {
        return $this->crons[$hook] ?? null;
    }
}
