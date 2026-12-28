<?php

namespace App\Http\Requests;

use App\Models\Plan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SignupRequest extends FormRequest
{
    public const COUNTRIES = ['Uganda', 'Kenya', 'Tanzania', 'Rwanda', 'South Sudan', 'DR Congo', 'Burundi', 'Other'];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->input('email'))),
            'business_name' => trim((string) $this->input('business_name')),
            'owner_name' => trim((string) $this->input('owner_name')),
            'phone' => trim((string) $this->input('phone')),
        ]);
    }

    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'integer', Rule::exists(Plan::class, 'id')->where('del_status', 'Live')],
            'business_name' => ['required', 'string', 'min:2', 'max:50'],
            'owner_name' => ['required', 'string', 'min:2', 'max:25'],
            'email' => ['required', 'email', 'max:50', Rule::unique('tbl_users', 'email_address')->where('del_status', 'Live')],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[\d\s\-()]{9,}$/'],
            'password' => ['required', 'string', 'min:8', 'max:25'],
            'country' => ['nullable', Rule::in(self::COUNTRIES)],
            'business_type' => ['nullable', Rule::in(array_keys(config('gokatale.business_types')))],
            'goal' => ['nullable', Rule::in(array_keys(config('gokatale.goals')))],
            'starter_menu' => ['nullable', 'boolean'],
            'website' => ['prohibited'],   // honeypot: people never fill it, bots do
        ];
    }

    public function messages(): array
    {
        return [
            'plan_id.*' => 'Please pick a plan.',
            'business_name.*' => 'Please enter your business name.',
            'owner_name.*' => 'Please enter your name.',
            'email.unique' => 'An account with this email already exists. Try logging in instead.',
            'email.*' => 'Please enter a valid email address.',
            'phone.*' => 'Please enter a valid phone number.',
            'password.*' => 'Use a password of 8 to 25 characters.',
            'website.prohibited' => 'Something went wrong, please try again.',
        ];
    }
}
