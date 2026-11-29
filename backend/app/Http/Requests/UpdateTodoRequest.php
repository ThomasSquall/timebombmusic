<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Todo;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/todo/{todo}
 *
 * Every field is optional: only the keys present in the body are changed.
 *  - name: non-empty string
 *  - notes: string, "" or null clears it
 *  - completed: boolean
 *  - due_date: "Y-m-d" (preferred), "d/m/Y", ISO 8601 datetime or ms timestamp
 *
 * Max 191 chars: string columns are created with defaultStringLength(191).
 */
class UpdateTodoRequest extends FormRequest
{
    /**
     * Ownership/admin is checked in the controller (403 with the API error body).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'name' => 'sometimes|required|string|max:191',
            'notes' => 'sometimes|nullable|string|max:191',
            'completed' => 'sometimes|boolean',
            'due_date' => ['sometimes', 'required', self::dueDateRule()],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(self::validationErrorResponse($validator));
    }

    /**
     * Todo endpoints answer errors with {error, code, message} (+ errors bag).
     */
    public static function validationErrorResponse(Validator $validator): JsonResponse
    {
        return response()->json([
            'error' => true,
            'code' => 101,
            'message' => $validator->errors()->first() ?: 'The given data was invalid.',
            'errors' => $validator->errors()->toArray(),
        ], 422);
    }

    /**
     * Shared rule for every due_date input (create and update).
     */
    public static function dueDateRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (Todo::normalizeDueDate($value) === null) {
                $fail('The due date is not a valid date (expected YYYY-MM-DD).');
            }
        };
    }
}
