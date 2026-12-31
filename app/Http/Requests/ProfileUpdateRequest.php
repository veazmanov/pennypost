<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\Username;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->filled('username')) {
            $this->merge(['username' => Str::lower(ltrim(trim((string) $this->input('username')), '@'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            'username' => [
                'sometimes',
                'required',
                'string',
                'min:'.Username::MIN,
                'max:'.Username::MAX,
                'regex:/^[a-z0-9_-]+$/',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            'public_profile' => ['sometimes', 'boolean'],
        ];
    }
}

