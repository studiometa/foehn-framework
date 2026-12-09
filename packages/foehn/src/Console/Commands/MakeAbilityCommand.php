<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Console\Commands;

use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\CliCommandInterface;
use Studiometa\Foehn\Console\GenerationRequest;
use Studiometa\Foehn\Console\Scaffolder;
use Studiometa\Foehn\Console\Stubs\AbilityInputStub;
use Studiometa\Foehn\Console\Stubs\AbilityStub;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Discovery\AbilityDiscovery;

use function Tempest\Support\str;

#[AsCliCommand(
    name: 'make:ability',
    description: 'Create a new ability class and its input DTO',
    longDescription: <<<'DOC'
        ## DESCRIPTION

        Creates a class with #[AsAbility] in `Abilities/`, and the input DTO that its
        __invoke() method takes. Føhn makes the JSON Schema of the input from the
        constructor of the DTO, and registers the ability with wp_register_ability().

        ## OPTIONS

        <name>
        : The ability name, with or without its namespace (e.g., 'find-events' or 'shop/find-products')

        [--class=<class>]
        : Custom class name (defaults to PascalCase of the name). The input DTO is the class name + Input

        [--label=<label>]
        : The label (defaults to the humanized name)

        [--description=<description>]
        : What the ability does and when to use it (defaults to the label). An agent reads it to choose the ability

        [--capability=<capability>]
        : The capability that the user must have to run the ability (defaults to 'edit_posts')

        [--namespace=<namespace>]
        : The namespace of the ability name, when the name has none (defaults to 'theme')

        [--public]
        : Show the ability to clients such as the REST API and the MCP adapter

        [--force]
        : Overwrite existing files. Also lets the command run in the production environment

        [--dry-run]
        : Write nothing. Show the files that would be written, or report that they exist

        [--format=<format>]
        : Output format. text (default) or json. json prints the written files, their status and the next steps

        ## EXAMPLES

            # Create an ability and its input DTO
            wp foehn make:ability find-events --description="Finds the events of a month."

            # Create a public ability that only editors can run
            wp foehn make:ability shop/update-stock --capability=edit_others_posts --public

            # Preview what would be created
            wp foehn make:ability find-events --dry-run --format=json
        DOC,
    writes: true,
)]
final class MakeAbilityCommand implements CliCommandInterface
{
    public function __construct(
        private readonly WpCli $cli,
        private readonly Scaffolder $scaffolder,
    ) {}

    public function __invoke(array $args, array $assocArgs): void
    {
        $name = $args[0] ?? null;

        if ($name === null) {
            $this->cli->error('Please provide an ability name.');

            return;
        }

        $slug = str_contains($name, '/') ? substr($name, (int) strrpos($name, '/') + 1) : $name;
        $fullName = str_contains($name, '/') ? $name : ($assocArgs['namespace'] ?? 'theme') . '/' . $name;
        $className = $assocArgs['class'] ?? str($slug)->pascal()->toString();
        $inputClass = $className . 'Input';
        $label = $assocArgs['label'] ?? str($slug)->kebab()->replace('-', ' ')->upperFirst()->toString();
        $description = $assocArgs['description'] ?? $label . '.';
        $arguments = [
            'name' => strtolower($fullName),
            'label' => $label,
            'description' => $description,
            'capability' => $assocArgs['capability'] ?? 'edit_posts',
        ];

        if (($assocArgs['public'] ?? null) !== null) {
            $arguments['public'] = true;
        }

        $this->scaffolder->scaffoldAll(
            [
                new GenerationRequest(
                    stub: AbilityStub::class,
                    discovery: AbilityDiscovery::class,
                    subdirectory: 'Abilities',
                    className: $className,
                    attributeArguments: $arguments,
                    // The input DTO is generated beside the ability, in the same namespace.
                    replacements: [
                        'use ' . AbilityInputStub::class . ";\n" => '',
                        'AbilityInputStub' => $inputClass,
                    ],
                ),
                new GenerationRequest(stub: AbilityInputStub::class, subdirectory: 'Abilities', className: $inputClass),
            ],
            $assocArgs,
            'Ability created',
            [
                "Edit the constructor of {$inputClass}: it is the JSON Schema of the input.",
                "Edit {$className}::__invoke(), and its description: an agent reads it to choose the ability.",
                'Check that discovery found it: wp foehn discovery:clear, then wp foehn inspect problems',
            ],
        );
    }
}
