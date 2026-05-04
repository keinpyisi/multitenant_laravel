<?php

namespace App\Http\Inputs\Admin;

use App\Http\Inputs\System\BaseInput;

class UserTenentInput extends BaseInput
{
    public ?string $tenant = null;

    public ?string $login_id = null;

    public ?string $password = null;

    public ?string $user_name = null;

    public ?array $ids = null; // for bulk delete

    public mixed $data = null;

    public static function fromArray(array $data): static
    {
        /** @var static $input */
        $input = parent::fromArray($data);

        $input->tenant = $data['tenant'] ?? null;
        $input->login_id = $data['login_id'] ?? null;
        $input->password = $data['password'] ?? null;
        $input->user_name = $data['user_name'] ?? null;
        $input->ids = $data['ids'] ?? null;
        $input->id = $data['id'] ?? null;
        $input->data = $data['data'] ?? null;

        return $input;
    }

    public function toDatabaseArray(): array
    {
        return [
            'login_id' => $this->login_id,
            'password' => $this->password,
            'user_name' => $this->user_name,
        ];
    }
}
