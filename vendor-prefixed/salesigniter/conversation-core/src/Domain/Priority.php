<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Domain;

/** A ticket's priority (Help Desk). Stored as a small number so lists sort by it: low 1 … urgent 4. */
enum Priority: int
{
    case Low = 1;
    case Normal = 2;
    case High = 3;
    case Urgent = 4;

    /** From a stored or posted value: the number, or the name ("high"); anything else is Normal. */
    public static function parse(mixed $value): self
    {
        if ($value instanceof self) {
            return $value;
        }
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return self::tryFrom((int) $value) ?? self::Normal;
        }
        if (is_string($value)) {
            foreach (self::cases() as $case) {
                if (strtolower($case->name) === strtolower(trim($value))) {
                    return $case;
                }
            }
        }

        return self::Normal;
    }

    public function key(): string
    {
        return strtolower($this->name);
    }

    public function label(): string
    {
        return $this->name;
    }
}
