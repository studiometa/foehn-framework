<?php

declare(strict_types=1);

namespace Tests\Fixtures\Abilities;

use Studiometa\Foehn\Attributes\AsAbility;

#[AsAbility(
    name: 'test/create-task',
    label: 'Create a task',
    description: 'Creates a task and returns it.',
    capability: 'publish_posts',
    public: true,
)]
final class CreateTaskAbility
{
    public function __invoke(TaskInput $input): TaskResult
    {
        return new TaskResult($input->title, $input->priority, $input->author, $input->tags);
    }
}
