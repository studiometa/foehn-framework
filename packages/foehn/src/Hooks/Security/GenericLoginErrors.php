<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Hooks\Security;

use InvalidArgumentException;
use Studiometa\Foehn\Attributes\AsFilter;

/**
 * Replace detailed login error messages with a generic one.
 *
 * By default WordPress reveals whether the username or the password was wrong,
 * which helps attackers enumerate valid accounts. This class returns a single
 * generic message for all login failures.
 *
 * The default message is translatable via the `foehn` text domain and can be
 * overridden with a standard gettext filter. `message` replaces it:
 *
 * ```php
 * new GenericLoginErrors(message: 'The login failed.')
 * ```
 */
final readonly class GenericLoginErrors
{
    /**
     * @param string|null $message The message for all login failures. Null gives the
     *   translated default message.
     */
    public function __construct(
        public ?string $message = null,
    ) {
        if ($message !== null && trim($message) === '') {
            throw new InvalidArgumentException(
                'GenericLoginErrors: `message` must not be empty. Give null for the default message.',
            );
        }
    }

    #[AsFilter('login_errors')]
    public function genericLoginError(): string
    {
        return $this->message ?? __('The credentials you entered are incorrect.', 'foehn');
    }
}
