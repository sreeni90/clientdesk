<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class WorkspaceRequest extends FormRequest
{
    public static function fieldRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'timezone' => ['required', 'string', 'timezone:all'],
            'locale' => ['required', 'string', 'in:en'],
        ];
    }

    public function rules(): array
    {
        return self::fieldRules();
    }
}
