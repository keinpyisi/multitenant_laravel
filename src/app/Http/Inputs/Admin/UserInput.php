<?php

namespace App\Http\Inputs\Admin;

use App\Http\Inputs\System\BaseInput;

class UserInput extends BaseInput
{
    public ?string $login_id = null;

    public ?string $password = null;

    public ?string $user_name = null;

    public ?int $created_user_id = null;

    public ?int $updated_user_id = null;

    public mixed $data = null;

    public mixed $ids = null;

    /**
     * Convert associative array to UserInput instance.
     */
    public static function fromArray(array $data): static
    {
        /** @var static $input */
        $input = parent::fromArray($data);

        $input->login_id = $data['login_id'] ?? null;
        $input->password = $data['password'] ?? null;
        $input->user_name = $data['user_name'] ?? null;
        $input->created_user_id = $data['created_user_id'] ?? null;
        $input->updated_user_id = $data['updated_user_id'] ?? null;
        $input->data = $data['data'] ?? null;
        $input->ids = $data['ids'] ?? null;
        $input->id = $data['id'] ?? null;

        return $input;
    }

    /**
     * Convert the input object to an array suitable for mass assignment.
     */
    public function toDatabaseArray(): array
    {
        return [
            'login_id' => $this->login_id,
            'password' => $this->password,
            'user_name' => $this->user_name,
            'name' => $this->user_name, // For legacy compatibility
            'insert_user_id' => $this->created_user_id,
            'update_user_id' => $this->updated_user_id,
        ];
    }
}
