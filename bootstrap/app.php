<?php

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\CheckIpBan;
use App\Http\Middleware\CheckSuspended;
use App\Http\Middleware\ContentSecurityPolicyMiddleware;
use App\Http\Middleware\NoStoreWhenSignedIn;
use App\Http\Middleware\OptionalSession;
use App\Http\Middleware\RequireHopAdminClient;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\ThrottleByNetwork;
use App\Http\Middleware\VerifyHopSignature;
use App\Http\Middleware\VerifyHubRequest;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // A first-time reader of a plain public bio page gets no session row and no cookies (see OptionalSession).
        $middleware->web(replace: [StartSession::class => OptionalSession::class]);
        $middleware->appendToGroup('web', [
            SetLocale::class,
            CheckSuspended::class,
            ContentSecurityPolicyMiddleware::class,
            NoStoreWhenSignedIn::class,
        ]);
        $middleware->validateCsrfTokens(except: ['internal/*', 'hop/events']);
        // The family cookies are plain text, read by the other apps and by scripts too: hop_lang (en, id, …), its one-time
        // marker hop_pref, and hop_theme (written by JavaScript only).
        $middleware->encryptCookies(except: [SetLocale::COOKIE, SetLocale::MIGRATED, 'hop_theme']);
        // `hop.auth` and `hop.token` come from hop/auth; `verified` is Laravel's (verification.notice goes to the hub).
        $middleware->alias([
            'admin' => AdminMiddleware::class,
            'ip.ban' => CheckIpBan::class,
            'hop.signed' => VerifyHopSignature::class,
            'hop.admin_client' => RequireHopAdminClient::class,
            'hub.signed' => VerifyHubRequest::class,
            'throttle' => ThrottleByNetwork::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The editor shows this message; Laravel's own is "Too Many Attempts.", in English and without a time. The signed
        // API of the hub keeps its own answers.
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if (! $request->expectsJson() || $request->is('api/*')) {
                return null;
            }
            app()->setLocale(SetLocale::fromRequest($request));
            $wait = max(1, (int) ($e->getHeaders()['Retry-After'] ?? 60));

            return response()->json(['message' => __('Too many requests in a short time. Try again in :seconds seconds.', ['seconds' => $wait])], 429, $e->getHeaders());
        });
        // A page or block that was deleted, in another tab for instance. Laravel's own message is English and names the class.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            $model = $e->getPrevious() instanceof ModelNotFoundException ? $e->getPrevious()->getModel() : null;
            if (! $request->expectsJson() || $request->is('api/*') || ! in_array($model, [BioPage::class, BioLink::class], true)) {
                return null;
            }
            app()->setLocale(SetLocale::fromRequest($request));

            return $model === BioLink::class
                ? response()->json(['gone' => 'block', 'message' => __('This block no longer exists. It was deleted.')], 404)
                : response()->json(['gone' => 'page', 'message' => __('This page no longer exists. It was deleted.')], 404);
        });
        // An expired CSRF token (session timed out while the editor stayed open) is not worth a bare 419 page.
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419 || ! $e->getPrevious() instanceof TokenMismatchException || $request->expectsJson()) {
                return null;
            }

            return redirect()->back()
                ->withInput($request->except(['_token', 'password']))
                ->with('session_expired', 'Your session expired. Please try again.');
        });
        // A body over post_max_size. The editor shows this reason next to the upload; Laravel's own is English.
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 413 || ! $request->expectsJson()) {
                return null;
            }
            app()->setLocale(SetLocale::fromRequest($request));

            return response()->json(['message' => __('The file is too large.')], 413);
        });
    })->create();
