<?php

declare(strict_types=1);

namespace Demo\Data;

/**
 * The print request form of a project page, as the visitor sent it.
 *
 * The form posts to its own section: `POST /projects/corridors/?foehn_sections=print-request`
 * runs `SingleController` and the page template like the full page, and returns only the
 * form. Føhn refuses a section `POST` from another origin before the controller runs,
 * so the form has no nonce and the project page stays in the page cache.
 *
 * The demo sends nothing: a real site sends a mail or stores the request here.
 */
final readonly class PrintRequest
{
    public const int MAX_LENGTH = 200;

    /**
     * @param array<string, string> $errors The message of each field that is not valid.
     */
    private function __construct(
        public string $name = '',
        public string $email = '',
        public array $errors = [],
        public bool $sent = false,
    ) {}

    /**
     * The form of this request: empty for a `GET`, read and validated for a `POST`.
     *
     * @param array<array-key, mixed> $fields The `$_POST` fields.
     */
    public static function fromRequest(string $method, array $fields): self
    {
        if (strtoupper($method) !== 'POST') {
            return new self();
        }

        $name = self::field($fields, 'name');
        $email = self::field($fields, 'email');
        $errors = [];

        if ($name === '') {
            $errors['name'] = __('Write your name.', 'demo-theme');
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = __('Write a valid email address.', 'demo-theme');
        }

        return new self($name, $email, $errors, $errors === []);
    }

    /**
     * @param array<array-key, mixed> $fields
     */
    private static function field(array $fields, string $name): string
    {
        $value = $fields[$name] ?? '';

        return is_string($value) ? mb_substr(trim(strip_tags($value)), 0, self::MAX_LENGTH) : '';
    }
}
