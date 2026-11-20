<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Wie in der Quelle: E-Mail wird getrimmt und klein geschrieben, die
     * Schreibweise der Adresse spielt fuer die Anmeldung keine Rolle.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : '',
        ]);
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'E-Mail und Passwort sind erforderlich.',
            'password.required' => 'E-Mail und Passwort sind erforderlich.',
        ];
    }
}
