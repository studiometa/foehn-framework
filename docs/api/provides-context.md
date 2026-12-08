# ProvidesContext

An exception that gives its own context to the [reporters](./exception-reporter). Implement it on an exception class when each report of that exception needs the same data, such as an order id.

## Signature

```php
<?php

namespace Studiometa\Foehn\Contracts;

interface ProvidesContext
{
    /**
     * @return array<string, scalar|null>
     */
    public function context(): array;
}
```

## Behavior

Føhn merges this context into the context that it gives to each `ExceptionReporter`. On a key that both have, the context of the caller of `Studiometa\Foehn\report()` wins. The values are flat: a scalar or `null`.

## Usage

```php
<?php

namespace App\Exceptions;

use RuntimeException;
use Studiometa\Foehn\Contracts\ProvidesContext;

final class PaymentFailed extends RuntimeException implements ProvidesContext
{
    public function __construct(
        private readonly int $orderId,
    ) {
        parent::__construct("The payment of order {$orderId} failed.");
    }

    public function context(): array
    {
        return ['order_id' => $this->orderId];
    }
}
```

## Related

- [Guide: Error Reporting](/guide/error-reporting#the-context-of-an-exception)
- [ExceptionReporter](./exception-reporter)
