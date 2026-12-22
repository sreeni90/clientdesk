<?php

namespace App\Enums;

enum Role: string
{
    case Member = 'member';
    case Manager = 'manager';
    case Owner = 'owner';

    /** Roles that can be stored on a membership row or granted by an invitation. */
    public static function assignable(): array
    {
        return [self::Member->value, self::Manager->value];
    }

    public function rank(): int
    {
        return match ($this) {
            self::Member => 1,
            self::Manager => 2,
            self::Owner => 3,
        };
    }

    public function atLeast(self $role): bool
    {
        return $this->rank() >= $role->rank();
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
