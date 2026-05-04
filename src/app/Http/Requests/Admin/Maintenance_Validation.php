<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Class Maintenance_Validation
 *
 * Validates IP addresses and optional maintenance-related fields for the admin panel.
 */
class Maintenance_Validation extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool Always returns true (authorization handled elsewhere)
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Define the validation rules for the form request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'allow_ip' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    $ips = preg_split('/\s+/', trim($value));
                    foreach ($ips as $ip) {
                        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
                            $fail("The IP address '$ip' is not valid.");
                        }
                    }
                },
            ],
        ];
    }

    /**
     * Custom error messages for rule violations.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'allow_ip.required' => 'An IP address is required.',
            'allow_ip.ip' => 'The IP address must be valid.',
            'maintenance_term.required' => 'The maintenance term is required.',
            'maintenance_term.string' => 'The maintenance term must be a string.',
        ];
    }

    /**
     * Mutate request input before validation.
     *
     * @return array<string, mixed>
     */
    public function prepareForValidation(): array
    {
        return $this->all();
    }

    /**
     * Handle what happens when validation fails.
     *
     * @throws ValidationException
     */
    protected function failedValidation(Validator $validator)
    {
        Log::error('Validation failed:', $validator->errors()->toArray());
        throw new ValidationException($validator);
    }
}
