<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\CompleteTodoRequest;
use App\Http\Requests\UpdateTodoRequest;
use App\Models\Todo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TodoController extends Controller
{
    public function getTodayTodos(): JsonResponse
    {
        $user = get_user_by_auth_header();
        return response()->json($user->todos()->whereDate('due_date', Todo::today())->get());
    }

    public function getTomorrowTodos(): JsonResponse
    {
        $user = get_user_by_auth_header();
        return response()->json($user->todos()->whereDate('due_date', Todo::tomorrow())->get());
    }

    public function getTodo(Todo $todo): JsonResponse
    {
        if (!$todo->isAccessibleBy(get_user_by_auth_header())) {
            return $this->forbidden();
        }

        return response()->json($todo);
    }

    public function getTodos(): JsonResponse
    {
        $user = get_user_by_auth_header();
        return response()->json($user->todos);
    }

    public function getAllTodos(): JsonResponse
    {
        $user = get_user_by_auth_header();

        if ($user->is_admin) {
            return response()->json(Todo::with('user')->get());
        }

        return $this->getTodos();
    }

    public function createTodo(Request $request): JsonResponse
    {
        $user = get_user_by_auth_header();

        if (!$user->is_admin) {
            return $this->forbidden();
        }

        $validator = Validator::make($request->all(), [
            'user_id' => 'required|integer|exists:users,id',
            'name' => 'required|string|max:191',
            'notes' => 'nullable|string|max:191',
            'due_date' => ['required', UpdateTodoRequest::dueDateRule()],
        ]);

        if ($validator->fails()) {
            return UpdateTodoRequest::validationErrorResponse($validator);
        }

        $data = $validator->validated();

        $todo = new Todo();
        $todo->user_id = (int) $data['user_id'];
        $todo->name = $data['name'];
        $todo->notes = $data['notes'] ?? '';
        $todo->completed = false;
        $todo->due_date = Todo::normalizeDueDate($data['due_date']);
        $todo->save();
        $todo->refresh();

        return response()->json([
            "error" => false,
            "code" => 100,
            "id" => $todo->id
        ]);
    }

    /**
     * Only the keys present in the body are changed (e.g. the calendar
     * drag&drop sends just due_date and must not touch "completed").
     */
    public function updateTodo(Todo $todo, UpdateTodoRequest $request): JsonResponse
    {
        if (!$todo->isAccessibleBy(get_user_by_auth_header())) {
            return $this->forbidden();
        }

        $data = $request->validated();

        if (array_key_exists('name', $data)) {
            $todo->name = $data['name'];
        }

        if (array_key_exists('notes', $data)) {
            // Column is a non-nullable string: "" / null clear the notes.
            $todo->notes = $data['notes'] ?? '';
        }

        if (array_key_exists('completed', $data)) {
            $todo->completed = (bool) $data['completed'];
        }

        if (array_key_exists('due_date', $data)) {
            $todo->due_date = Todo::normalizeDueDate($data['due_date']);
        }

        $todo->save();
        $todo->refresh();

        return response()->json([
            "error" => false,
            "code" => 100
        ]);
    }

    public function completeTodo(Todo $todo, CompleteTodoRequest $request): JsonResponse
    {
        if (!$todo->isAccessibleBy(get_user_by_auth_header())) {
            return $this->forbidden();
        }

        $todo->completed = $request->boolean('completed');
        $todo->save();
        $todo->refresh();

        return response()->json([
            "error" => false,
            "code" => 100
        ]);
    }

    public function deleteTodo(Todo $todo): JsonResponse
    {
        if (!$todo->isAccessibleBy(get_user_by_auth_header())) {
            return $this->forbidden();
        }

        $todo->delete();

        return response()->json([
            "error" => false,
            "code" => 100
        ]);
    }

    private function forbidden(): JsonResponse
    {
        return response()->json([
            "error" => true,
            "code" => 101,
            "message" => "You are not allowed to access this todo",
        ], 403);
    }
}
