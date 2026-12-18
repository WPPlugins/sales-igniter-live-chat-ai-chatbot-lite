<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Domain;

/**
 * Copy-with for records built from readonly promoted properties: the constructor parameter names must equal the
 * property names (they do in every record of this package).
 */
trait Immutable
{
    /** @param array<string, mixed> $changes */
    public function with(array $changes): static
    {
        $values = get_object_vars($this);
        foreach ($changes as $key => $value) {
            if (! array_key_exists($key, $values)) {
                throw new \InvalidArgumentException(static::class . ' has no field ' . $key);
            }
            $values[$key] = $value;
        }

        /** @phpstan-ignore new.static */
        return new static(...$values);
    }
}
