<?php

use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is('staff') || $request->is('staff/*')) {
                return route('staff.login');
            }

            return route('login');
        });
        $middleware->alias([
            'staff.password.change' => \App\Http\Middleware\EnsureStaffPasswordChange::class,
        ]);
        $middleware->validateCsrfTokens();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (PostTooLargeException $exception, Request $request) {
            if ($request->is('applications') && $request->isMethod('post')) {
                return redirect()
                    ->route('registration.form')
                    ->withErrors([
                        'upload_total' => 'ទំហំឯកសារសរុបធំពេក។ សូមរក្សាទំហំឯកសារនីមួយៗក្រោម 15 MB និងទំហំសរុបក្រោម 50 MB។',
                    ]);
            }

            if ($request->is('test-taking-staff-registrations') && $request->isMethod('post')) {
                return redirect()
                    ->route('test-taking-staff.form')
                    ->withInput()
                    ->withErrors([
                        'upload_total' => 'ទំហំឯកសារសរុបធំពេក។ សូមរក្សាទំហំឯកសារនីមួយៗក្រោម 15 MB និងទំហំសរុបក្រោម 50 MB។',
                    ]);
            }

            return null;
        });

        $handleTokenMismatch = static function (Request $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'ទំព័របានផុតកំណត់ សូមព្យាយាមម្តងទៀត។',
                ], 419);
            }

            $fallbackUrl = match (true) {
                $request->is('trainee-check', 'trainee-check/*') => route('trainee.check'),
                $request->is('staff', 'staff/*') => route('staff.login'),
                $request->is('admin', 'admin/*') => route('login'),
                default => url()->previous() ?: route('portal.home'),
            };

            return redirect($fallbackUrl)
                ->withInput($request->except(['password', 'password_confirmation', '_token']))
                ->withErrors([
                    'session' => 'ទំព័របានផុតកំណត់ សូមព្យាយាមម្តងទៀត។',
                ]);
        };

        $exceptions->render(function (TokenMismatchException $exception, Request $request) use ($handleTokenMismatch) {
            return $handleTokenMismatch($request);
        });

        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) use ($handleTokenMismatch) {
            if ($exception->getStatusCode() === 419) {
                return $handleTokenMismatch($request);
            }

            return null;
        });
    })->create();
