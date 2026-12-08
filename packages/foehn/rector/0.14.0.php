<?php

declare(strict_types=1);

use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Name\FullyQualified;
use Rector\Arguments\NodeAnalyzer\ArgumentAddingScope;
use Rector\Arguments\Rector\ClassMethod\ArgumentAdderRector;
use Rector\Arguments\ValueObject\ArgumentAdder;
use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\MethodCall\RenameMethodRector;
use Rector\Renaming\ValueObject\MethodCallRename;

/**
 * The renames of Føhn 0.14.0, with the built-in rules of Rector only.
 *
 *     vendor/bin/rector process --config=vendor/studiometa/foehn/rector/0.14.0.php theme/
 *
 * The other breaking changes of 0.14.0 have no rule: the values of `FoehnConfig` and of
 * the array of `Kernel::boot()` move to config files of their own. CHANGELOG.md says how.
 */
return RectorConfig::configure()
    // `Kernel::getFoehnConfig()` is removed. `$kernel->getFoehnConfig()` becomes
    // `$kernel->get(FoehnConfig::class)`, which reads the config from the container.
    ->withConfiguredRule(ArgumentAdderRector::class, [
        new ArgumentAdder(
            'Studiometa\Foehn\Kernel',
            'getFoehnConfig',
            0,
            'class',
            new ClassConstFetch(new FullyQualified('Studiometa\Foehn\Config\FoehnConfig'), 'class'),
            null,
            ArgumentAddingScope::SCOPE_METHOD_CALL,
        ),
    ])
    ->withConfiguredRule(RenameMethodRector::class, [
        new MethodCallRename('Studiometa\Foehn\Kernel', 'getFoehnConfig', 'get'),
    ]);
