<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Inertia\Inertia;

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
    }
      public function render($request, Throwable $e)
    {
        // ✅ 1) Spatie (permission / role middleware)
        if ($e instanceof UnauthorizedException) {
            return $this->renderForbidden($request);
        }

        // ✅ 2) Cualquier HttpException con status 403 (abort(403), AccessDenied, etc.)
        if ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 403) {
            return $this->renderForbidden($request);
        }

        return parent::render($request, $e);
    }

    private function renderForbidden($request)
    {
        // Petición Inertia
        if ($request->header('X-Inertia')) {
            return Inertia::render('Errors/Forbidden')
                ->toResponse($request)
                ->setStatusCode(403);
        }

        // Fallback no-inertia
        return response()->view('errors.403', [], 403);
    }

}
