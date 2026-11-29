<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PostThreadRequest extends FormRequest
{
    public const MAX_PARTICIPANTS = 20;

    public function authorize(): bool
    {
        return auth('api')->user() !== null;
    }

    /**
     * participants: ids of the OTHER users to start the thread with (the current user is added automatically).
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'participants' => ['required', 'array', 'min:1', 'max:' . self::MAX_PARTICIPANTS],
            'participants.*' => ['required', 'integer', 'distinct', 'exists:users,id'],
        ];
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Requires authentication',
        ], 401));
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors(),
        ], 422));
    }
}
