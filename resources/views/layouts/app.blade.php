<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @auth data-member @endauth>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ trim(($pageTitle ?? '') ?: config('app.name').' - '.__('One link in bio for everything you do')) }}</title>
        <meta name="description" content="Build and manage your link-in-bio pages, blocks and analytics in BioHop.">
        <link rel="icon" href="{{ route('brand.favicon') }}" type="image/svg+xml">
        {{-- Signed-in screens (dashboard, editor, settings) stay out of search; robots.txt also keeps crawlers away. --}}
        <meta name="robots" content="noindex, nofollow">
        {{-- Apply the family theme (cookie hop_theme) and the optional Clean style (cookie hop_ui) before first paint (no light flash in dark mode) --}}
        <script nonce="{{ Vite::cspNonce() }}">
            if (/(?:^|; )hop_ui=clean(?:;|$)/.test(document.cookie)) document.documentElement.dataset.ui = 'clean';
        </script>
        @include('partials.hop-prefs')
        <x-hop::fonts />
        @include('partials.hop-ui')
        @stack('scripts-head')
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @stack('styles')
    </head>
    <body class="app-bg min-h-screen">
        <x-session-expired-notice />
        @auth
            @php
                $user = auth()->user();
                $isAdmin = $user->isAdmin();
                $sectionTitle = trim(\Illuminate\Support\Str::after($pageTitle ?? '', ' - ')) ?: 'BioHop';
            @endphp
            <div x-data="{ nav: false }" x-init="$watch('nav', open => $nextTick(() => (open ? $refs.navClose : $refs.navOpen).focus({ preventScroll: true })))" @keydown.escape.window="nav = false" class="lg:pl-68">
                {{-- Sidebar: floating glass panel on desktop, drawer on mobile --}}
                <div x-show="nav" x-cloak x-transition.opacity @click="nav = false" class="fixed inset-0 z-40 bg-slate-950/40 backdrop-blur-xs lg:hidden"></div>
                {{-- Closed on phones from the first paint, and out of reach of the Tab key: Alpine takes the two classes off when the menu opens. --}}
                <aside class="fixed inset-y-0 left-0 z-50 w-68 p-3 -translate-x-full max-lg:invisible transition-[translate,visibility] duration-300 ease-out lg:translate-x-0"
                       :class="{ '-translate-x-full max-lg:invisible': ! nav }"
                       @click="if ($event.target.closest('a')) nav = false">
                    <div class="glass flex h-full flex-col rounded-3xl">
                        <div class="flex h-16 items-center justify-between px-5">
                            <a href="{{ route('bio.index') }}" class="flex items-center gap-2.5">
                                <x-wordmark class="h-9 w-auto" />
                                @if ($isAdmin)
                                    <span class="chip-blue">{{ __('Admin') }}</span>
                                @endif
                            </a>
                            <button type="button" class="icon-btn lg:hidden" x-ref="navClose" @click="nav = false" aria-label="{{ __('Close menu') }}">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>
                            </button>
                        </div>
                        {{-- One scroll area for the menu, the footer list and the family line, so on a phone the footer scrolls with the menu. --}}
                        <div class="flex min-h-0 flex-1 flex-col overflow-y-auto px-3 pb-3">
                            <nav>
                                @include('partials.nav', ['isAdmin' => $isAdmin])
                            </nav>
                            {{-- The footer of every HOP dashboard: the same links in the same order (Help, Feedback, Terms, Privacy, Changelog, GitHub, Announcement; Feedback only where a hub address is set), then the family line. --}}
                            <div class="hop-pal mt-auto pt-6" role="group" aria-label="{{ __('Colours') }}">
                                <p class="hop-pal-label">{{ __('Colours') }}</p>
                                <div class="hop-pal-row">
                                    @foreach (['classic' => 'Classic', 'mist' => 'Mist', 'sand' => 'Sand'] as $key => $label)
                                        <button type="button" data-palette-choice="{{ $key }}" aria-pressed="{{ $key === 'classic' ? 'true' : 'false' }}"><i class="sw-{{ $key }}"></i><span>{{ __($label) }}</span></button>
                                    @endforeach
                                </div>
                            </div>
                            <nav class="hop-side-links" aria-label="{{ __('More') }}">
                                <ul>
                                    <li><a href="{{ route('pages.help') }}">{{ __('Help') }}</a></li>
                                    @if ($feedbackUrl = \App\Support\Feedback::url())
                                        <li><a href="{{ $feedbackUrl }}" target="_blank" rel="noopener">{{ __('Feedback') }}</a></li>
                                    @endif
                                    <li><a href="{{ route('pages.terms') }}">{{ __('Terms') }}</a></li>
                                    <li><a href="{{ route('pages.privacy') }}">{{ __('Privacy') }}</a></li>
                                    <li><a href="{{ route('changelog') }}">{{ __('Changelog') }}</a></li>
                                    <li><a href="https://github.com/navi-crwn/BioHop" rel="noopener">GitHub</a></li>
                                    <li><a href="https://hel.ink/announcements" rel="noopener">{{ __('Announcement') }}</a></li>
                                </ul>
                            </nav>
                            {{-- Last in the sidebar, at the bottom left: the family line (it used to sit under the page content). --}}
                            <div class="hop-family-side px-2 pt-2">@include('partials.family-row')</div>
                        </div>
                    </div>
                </aside>

                {{-- Top bar --}}
                <header class="app-topbar sticky top-0 z-30 px-3 pt-3 sm:px-5">
                    <div class="glass glass-bar flex h-14 items-center gap-2 rounded-2xl px-2 sm:px-3">
                        <button type="button" class="icon-btn lg:hidden" x-ref="navOpen" @click="nav = true" aria-label="{{ __('Open menu') }}">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h10"/></svg>
                        </button>
                        <p class="truncate pl-1 text-sm font-semibold text-ink">{{ $sectionTitle }}</p>
                        <div class="ml-auto flex items-center gap-1.5">
                            <a href="{{ route('bio.create') }}" class="btn-primary" aria-label="{{ __('New bio') }}">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                                <span class="hidden sm:inline">{{ __('New bio') }}</span>
                            </a>
                            <x-hop::language-switcher />
                            <button type="button" data-call="toggleTheme" id="theme-toggle-button" class="icon-btn" aria-label="{{ __('Toggle theme') }}" title="{{ __('Toggle theme') }}">
                                <svg class="h-[18px] w-[18px] dark:hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M20 14.5A8 8 0 0 1 9.5 4 8 8 0 1 0 20 14.5Z"/></svg>
                                <svg class="hidden h-[18px] w-[18px] dark:block" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="4"/><path stroke-linecap="round" d="M12 2v2m0 16v2M4.9 4.9l1.4 1.4m11.4 11.4 1.4 1.4M2 12h2m16 0h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
                            </button>
                            <x-hop::account-menu :user="$user" :settings-url="route('settings')" :account-url="\App\Models\User::hubUrl('settings')" :logout-url="route('logout')" />
                        </div>
                    </div>
                </header>

                <main class="app-shell px-3 pb-10 pt-4 sm:px-5 sm:pt-6">
                    <div class="mx-auto w-full @yield('container-width', 'max-w-(--breakpoint-xl) 2xl:max-w-(--breakpoint-2xl)') space-y-5">
                        @unless ($user->hasVerifiedEmail())
                            <div class="glass flex flex-col gap-3 rounded-2xl border-amber-400/40 px-4 py-3 sm:flex-row sm:items-center">
                                <div class="flex flex-1 items-start gap-3">
                                    <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-amber-500/15 text-amber-600 dark:text-amber-300">!</span>
                                    <p class="text-sm text-ink">{!! __('Verify your email at HOP ID to publish bio pages. The verification link went to :email.', ['email' => '<strong>'.e($user->email).'</strong>']) !!}</p>
                                </div>
                                <a href="{{ \App\Models\User::hubUrl('settings') }}" class="btn-soft btn-sm w-full sm:w-auto">{{ __('Open HOP ID') }}</a>
                            </div>
                        @endunless
                        @isset($header)
                            <div>{{ $header }}</div>
                        @endisset
                        @hasSection('content')
                            @yield('content')
                        @else
                            {{ $slot ?? '' }}
                        @endif
                    </div>
                </main>
            </div>
        @else
            <div class="min-h-screen">
                <main>
                    @hasSection('content')
                        @yield('content')
                    @else
                        {{ $slot ?? '' }}
                    @endif
                </main>
            </div>
        @endauth
        <script nonce="{{ Vite::cspNonce() }}">
            window.toggleTheme = function () {
                const isDark = document.documentElement.classList.toggle('dark');
                window.hopPrefs.setTheme(isDark); // cookie hop_theme for the whole family, and the old key
                window.dispatchEvent(new CustomEvent('theme-changed'));
            };
        </script>
        @stack('scripts')
    </body>
</html>
