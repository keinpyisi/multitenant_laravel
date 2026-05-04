<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class EnumNameOrValue implements ValidationRule
{
    private string $enumClass;

    /** @var array<string> enum names */
    private array $names;

    /** @var array<string> enum values */
    private array $values;

    /**
     * @param  class-string<BackedEnum|UnitEnum>  $enumClass
     */
    public function __construct(string $enumClass)
    {
        if (! enum_exists($enumClass)) {
            throw new \InvalidArgumentException("{$enumClass} is not an enum.");
        }
        $this->enumClass = $enumClass;

        $this->names = array_map(static fn ($c) => $c->name, $enumClass::cases());
        $this->values = array_map(
            static fn ($c) => property_exists($c, 'value') ? (string) $c->value : $c->name,
            $enumClass::cases(),
        );
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return; // nullable is handled outside; treat empty as pass here
        }

        $v = (string) $value;

        if (in_array($v, $this->names, true)) {
            return; // matches enum NAME
        }
        if (in_array($v, $this->values, true)) {
            return; // matches enum VALUE (label)
        }

        $fail("{$attribute} は不正な値です。許可: ".implode(', ', array_merge($this->values)));
    }
}
