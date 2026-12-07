<?php

namespace App\Exceptions;

use App\Utility\NgeniusUtility;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $e) {
            //
        });
    }

    public function render($request, Throwable $e)
    {
        if ($e instanceof Redirectingexception) {
            return redirect()->back();
        }

        // Instead of the bare "Page Expired" screen: go back to the form with what was
        // typed, and say to press save again. (Never for JSON/AJAX calls.)
        if ($e instanceof TokenMismatchException && !$request->expectsJson()) {
            flash(translate('Your session timed out. Nothing was saved — please press Update again.'))->warning();

            return redirect()->back()->withInput($request->except(['_token', 'password', 'password_confirmation', 'current_password']));
        }

        if ($e instanceof NotFoundHttpException && $this->isStaticAssetRequest($request)) {
            return response('', 404);
        }

        // (A vendor hook here sent /customer-products/admin errors to a licence check that could
        // sign the visitor in as admin. Removed.)
        if($this->isHttpException($e))
        {
            return parent::render($request, $e);
        }
        else
        {
            return parent::render($request, $e);
        }
    }

    protected function isStaticAssetRequest($request): bool
    {
        $extension = strtolower(pathinfo((string) $request->path(), PATHINFO_EXTENSION));

        return in_array($extension, [
            'png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'css', 'js', 'map',
            'woff', 'woff2', 'ttf', 'eot', 'ico',
        ], true);
    }
}