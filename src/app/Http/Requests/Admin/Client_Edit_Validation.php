<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Class Client_Edit_Validation
 *
 * Handles validation rules and error handling for client edit operations in the admin panel.
 */
class Client_Edit_Validation extends FormRequest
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
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed> Validation rules for client edit form fields
     */
    public function rules(): array
    {
        return [
            'client_name' => ['required', 'string', 'max:255'],
            'kana' => ['required', 'string', 'max:255'],
            'logo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'genre' => ['nullable', 'string', 'max:255'],
            'person_in_charge' => ['nullable', 'string', 'max:255'],
            'tel' => ['nullable', 'string', 'max:15'],
            'address' => ['nullable', 'string', 'max:255'],
            'post_code' => ['nullable', 'string', 'max:10'],
            'fax_number' => ['nullable', 'string', 'max:15'],
            'e_mail' => ['nullable', 'email', 'max:255'],
            'homepage' => ['nullable', 'url', 'max:255'],
            'support_mail' => ['nullable', 'email', 'max:255'],
            'note' => ['nullable', 'string'],
        ];
    }

    /**
     * Define custom error messages for specific validation failures.
     *
     * @return array<string, string> Translated error messages for form fields
     */
    public function messages(): array
    {
        return [
            'client_name.required' => __('validation.required', [
                'attribute' => 'client_name',
            ]),
            'client_name.string' => __('validation.string', [
                'attribute' => 'client_name',
            ]),
            'client_name.max' => __('validation.max.string', [
                'attribute' => 'client_name',
                'max' => 255,
            ]),
            'kana.required' => __('validation.required', [
                'attribute' => 'kana',
            ]),
            'kana.string' => __('validation.string', ['attribute' => 'kana']),
            'kana.max' => __('validation.max.string', [
                'attribute' => 'kana',
                'max' => 255,
            ]),
            'logo.file' => __('validation.file', ['attribute' => 'logo']),
            'logo.image' => __('validation.image', ['attribute' => 'logo']),
            'logo.mimes' => __('validation.mimes', ['attribute' => 'logo']),
            'logo.max' => __('validation.max.file', [
                'attribute' => 'logo',
                'max' => 2048,
            ]),
            'genre.string' => __('validation.string', ['attribute' => 'genre']),
            'genre.max' => __('validation.max.string', [
                'attribute' => 'genre',
                'max' => 255,
            ]),
            'person_in_charge.string' => __('validation.string', [
                'attribute' => 'person_in_charge',
            ]),
            'person_in_charge.max' => __('validation.max.string', [
                'attribute' => 'person_in_charge',
                'max' => 255,
            ]),
            'tel.string' => __('validation.string', ['attribute' => 'tel']),
            'tel.max' => __('validation.max.string', [
                'attribute' => 'tel',
                'max' => 15,
            ]),
            'address.string' => __('validation.string', [
                'attribute' => 'address',
            ]),
            'address.max' => __('validation.max.string', [
                'attribute' => 'address',
                'max' => 255,
            ]),
            'post_code.string' => __('validation.string', [
                'attribute' => 'post_code',
            ]),
            'post_code.max' => __('validation.max.string', [
                'attribute' => 'post_code',
                'max' => 10,
            ]),
            'fax_number.string' => __('validation.string', [
                'attribute' => 'fax_number',
            ]),
            'fax_number.max' => __('validation.max.string', [
                'attribute' => 'fax_number',
                'max' => 15,
            ]),
            'e_mail.email' => __('validation.email', ['attribute' => 'e_mail']),
            'e_mail.max' => __('validation.max.string', [
                'attribute' => 'e_mail',
                'max' => 255,
            ]),
            'homepage.url' => __('validation.url', ['attribute' => 'homepage']),
            'homepage.max' => __('validation.max.string', [
                'attribute' => 'homepage',
                'max' => 255,
            ]),
            'support_mail.email' => __('validation.email', [
                'attribute' => 'support_mail',
            ]),
            'support_mail.max' => __('validation.max.string', [
                'attribute' => 'support_mail',
                'max' => 255,
            ]),
            'note.string' => __('validation.string', ['attribute' => 'note']),
        ];
    }

    /**
     * Prepare the data for validation.
     *
     * @return array<string, mixed> All request inputs
     */
    public function prepareForValidation(): array
    {
        return $this->all();
    }

    /**
     * Customize the behavior when validation fails.
     *
     * @throws ValidationException
     */
    protected function failedValidation(Validator $validator)
    {
        Log::error('Validation failed:', $validator->errors()->toArray());
        throw new ValidationException($validator);
    }
}
