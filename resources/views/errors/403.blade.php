@php
    app()->setLocale(\App\Http\Middleware\SetLocale::fromRequest(request()));
    $reason = isset($exception) ? trim((string) $exception->getMessage()) : '';
    // The framework's own words ("Forbidden", "This action is unauthorized.") say nothing the heading does not.
    $reason = in_array($reason, ['', 'Forbidden', 'This action is unauthorized.'], true) ? '' : $reason;
@endphp
{{-- No access: another member's editor or analytics, an admin page for a member, a page locked by moderation. Same
     look as 404 and a way back. App-local for now; it moves to the shared hop-ui error page once that ships. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-950 text-white">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title>{{ __('No access') }} - BioHop</title>
        <link rel="icon" href="{{ route('brand.favicon') }}" type="image/png">
        <x-hop::fonts />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <style>
            body {font-family: 'Inter', sans-serif;}
        </style>
    </head>
    <body class="min-h-full bg-linear-to-br from-slate-950 via-slate-900 to-slate-950 text-white">
        <main class="flex min-h-screen flex-col items-center justify-center px-6 text-center">
            <div class="flex flex-col items-center">
                <img src="{{ route('brand.logo') }}" alt="BioHop logo" class="h-16 w-16 rounded-full shadow-lg">
                <p class="mt-4 text-sm uppercase tracking-[0.4em] text-white/60">BioHop</p>
            </div>
            <h1 class="mt-4 text-4xl font-semibold">{{ __('No access') }}</h1>
            <p class="mt-2 max-w-md text-white/70">{{ __('You do not have access to this page. It may belong to another account.') }}</p>
            @if ($reason !== '')
                <p class="mt-2 max-w-md text-sm text-white/60">{{ __($reason) }}</p>
            @endif
            <div class="mt-6 flex flex-wrap items-center justify-center gap-4">
                @auth
                    <a href="{{ route('bio.index') }}" class="rounded-2xl bg-blue-600 px-6 py-3 font-semibold text-white shadow-lg shadow-blue-500/40">{{ __('Back to my pages') }}</a>
                @else
                    <a href="{{ url('/') }}" class="rounded-2xl bg-blue-600 px-6 py-3 font-semibold text-white shadow-lg shadow-blue-500/40">{{ __('Back to homepage') }}</a>
                @endauth
            </div>
        </main>
    </body>
</html>
