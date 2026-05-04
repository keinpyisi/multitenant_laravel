<?php

namespace App\Http\Inputs\Admin;

use App\Http\Inputs\System\BaseInput;

class TenantInput extends BaseInput
{
    public ?string $client_name = null;

    public ?string $account_name = null;

    public ?string $domain = null;

    public ?string $database = null;

    public ?string $kana = null;

    public ?string $logo = null;

    public ?string $genre = null;

    public ?string $person_in_charge = null;

    public ?string $tel = null;

    public ?string $address = null;

    public ?string $post_code = null;

    public ?string $fax_number = null;

    public ?string $e_mail = null;

    public ?string $homepage = null;

    public ?string $support_mail = null;

    public ?string $note = null;

    public ?string $tenent_unique_key = null;

    public mixed $data = null;

    /**
     * Create an instance from an associative array.
     */
    public static function fromArray(array $data): static
    {
        /** @var static $input */
        $input = parent::fromArray($data);
        $input->data = $data['data'] ?? null;

        return $input;
    }

    /**
     * Convert to array suitable for Tenant::create()
     */
    public function toArray(): array
    {
        return [
            'client_name' => $this->client_name,
            'account_name' => $this->account_name,
            'domain' => $this->domain,
            'database' => $this->database,
            'kana' => $this->kana,
            'logo' => $this->logo,
            'genre' => $this->genre,
            'person_in_charge' => $this->person_in_charge,
            'tel' => $this->tel,
            'address' => $this->address,
            'post_code' => $this->post_code,
            'fax_number' => $this->fax_number,
            'e_mail' => $this->e_mail,
            'homepage' => $this->homepage,
            'support_mail' => $this->support_mail,
            'note' => $this->note,
            'tenent_unique_key' => $this->tenent_unique_key,
        ];
    }
}
