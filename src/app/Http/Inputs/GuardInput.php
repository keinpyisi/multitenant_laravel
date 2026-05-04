<?php

namespace App\Http\Inputs;

use App\Http\Inputs\System\BaseInput;

class GuardInput extends BaseInput
{
    public ?string $guard_name = null;

    public ?array $permission_ids = null;

    public ?string $name = null;

    public ?array $role_ids = null;

    public mixed $permission_name = null;

    public static function fromArray(array $data): static
    {
        /** @var static $input */
        $input = parent::fromArray($data);
        $input->guard_name = $data['guard_name'] ?? null;
        $input->permission_ids = $data['permission_ids'] ?? null;
        $input->name = $data['name'] ?? null;
        $input->role_ids = $data['role_ids'] ?? null;
        $input->permission_name = isset($data['permission_name'])
          ? (is_array($data['permission_name'])
            ? $data['permission_name']
            : [$data['permission_name']])
          : null;

        return $input;
    }
}
