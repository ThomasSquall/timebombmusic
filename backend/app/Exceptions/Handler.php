<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        // ApiException carries the HTTP status in its code (401, 403, ...).
        $this->renderable(function (ApiException $e, Request $request) {
            $status = (int) $e->getCode();
            if ($status < 400 || $status > 599) {
                $status = 500;
            }

            $body = $e->hasDetails() ? $e->getDetails() : [];
            $body['message'] = $e->getMessage() !== '' ? $e->getMessage() : ($body['message'] ?? 'Error');

            return response()->json($body, $status);
        });

        // Missing route-model bindings (e.g. /api/todo/999) and unknown API routes.
        $this->renderable(function (NotFoundHttpException $e, Request $request) {
            if (!$request->is('api/*')) {
                return null;
            }

            return response()->json([
                'error' => true,
                'code' => 101,
                'message' => 'Not found',
            ], 404);
        });
    }

    /**
     * API routes always answer with JSON (validation => 422 {message, errors}),
     * even when the client does not send an Accept: application/json header.
     */
    protected function shouldReturnJson($request, Throwable $e)
    {
        return $request->is('api/*') || $request->is('broadcasting/*') || parent::shouldReturnJson($request, $e);
    }
}
