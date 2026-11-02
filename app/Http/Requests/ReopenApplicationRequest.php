<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReopenApplicationRequest extends FormRequest
{
    public const MESSAGE_MAX_LENGTH = 500;

    public function authorize(): bool
    {
        return $this->user()->can('reopenAsStudent', $this->route('application'));
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'message' => ['nullable', 'string', 'max:'.self::MESSAGE_MAX_LENGTH],
        ];
    }
}
