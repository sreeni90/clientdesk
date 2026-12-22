<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class InstallRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'owner_email' => User::normalizeEmail($this->input('owner_email')),
            'app_url' => rtrim((string) $this->input('app_url'), '/'),
        ]);
    }

    public function rules(): array
    {
        return [
            'app_name' => ['required', 'string', 'max:60', 'regex:/^[^"\\\\$\r\n]+$/'],
            'app_url' => ['required', 'url:http,https', 'max:255'],
            'db_driver' => ['required', Rule::in(['mysql', 'mariadb'])],
            'db_host' => ['required', 'string', 'max:255'],
            'db_port' => ['required', 'integer', 'between:1,65535'],
            'db_database' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_$-]+$/'],
            'db_username' => ['required', 'string', 'max:80'],
            'db_password' => ['nullable', 'string', 'max:255'],
            'owner_name' => ['required', 'string', 'max:120'],
            'owner_email' => ['required', 'email', 'max:255'],
            'owner_password' => ['required', 'confirmed', 'max:1024', Password::min(12)->mixedCase()->numbers()],
            'workspace_name' => ['required', 'string', 'max:120'],
            'timezone' => ['required', 'timezone:all'],
            'mail_host' => ['nullable', 'string', 'max:255'],
            'mail_port' => ['nullable', 'required_with:mail_host', 'integer', 'between:1,65535'],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'mail_scheme' => ['nullable', Rule::in(['smtp', 'smtps'])],
            'mail_from_address' => ['nullable', 'required_with:mail_host', 'email', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $url = (string) $this->input('app_url');
            $host = (string) parse_url($url, PHP_URL_HOST);
            $local = in_array($host, ['localhost', '127.0.0.1'], true) || str_ends_with($host, '.test');
            if (! str_starts_with($url, 'https://') && ! $local) {
                $validator->errors()->add('app_url', 'Use the HTTPS address of this installation.');
            }
        }];
    }
}
