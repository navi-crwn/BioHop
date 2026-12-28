<x-app-layout>
    <x-slot name="pageTitle">BioHop - {{ $bioPage->title }} · {{ __('Analytics') }}</x-slot>
    <x-page-header :title="$bioPage->title" :subtitle="preg_replace('#^https?://#', '', public_url('b/'.$bioPage->slug))">
        <x-slot name="actions">
            <nav class="glass-inset flex rounded-xl p-0.5" aria-label="{{ __('Period') }}">
                @foreach ([7, 30] as $range)
                    <a href="{{ route('bio.analytics', ['bioPage' => $bioPage, 'days' => $range]) }}" @if ($days === $range) aria-current="page" @endif
                       class="rounded-lg px-3 py-1 text-xs font-medium transition {{ $days === $range ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' : 'text-muted hover:text-ink' }}">{{ __(':days d', ['days' => $range]) }}</a>
                @endforeach
            </nav>
            @if ($bioPage->is_published)
                <a href="{{ public_url('b/'.$bioPage->slug.'/qr') }}" target="_blank" rel="noopener" class="btn-ghost btn-sm">{{ __('QR code') }}</a>
            @endif
            <a href="{{ route('bio.edit', $bioPage) }}" class="btn-soft btn-sm">{{ __('Edit') }}</a>
            @if ($bioPage->is_published)
                <a href="{{ public_url('b/'.$bioPage->slug) }}" target="_blank" rel="noopener" class="btn-primary btn-sm">{{ __('View live') }}</a>
            @endif
        </x-slot>
    </x-page-header>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="stat"><p class="stat-label">{{ __('Views') }}</p><p class="stat-value">{{ \Hop\Ui\Format::number($stats['totalViews']) }}</p></div>
        <div class="stat"><p class="stat-label">{{ __('Link clicks') }}</p><p class="stat-value">{{ \Hop\Ui\Format::number($stats['totalClicks']) }}</p></div>
        <div class="stat"><p class="stat-label">{{ __('Click rate') }}</p><p class="stat-value">{{ \Hop\Ui\Format::number($stats['ctr'], floor($stats['ctr']) == $stats['ctr'] ? 0 : 2) }}%</p></div>
        <div class="stat"><p class="stat-label">{{ __('Active links') }}</p><p class="stat-value">{{ \Hop\Ui\Format::number($stats['activeLinks']) }}</p></div>
    </div>
    {{-- Views and the counters on the blocks are kept for good; the click log behind the charts is kept 30 days. --}}
    <p class="text-xs text-muted">{{ __('These numbers and the top links count since the page was made. The charts and lists below show the last :days days.', ['days' => $days]) }}</p>

    <div class="grid gap-3 lg:grid-cols-3">
        <section class="glass-card min-w-0 lg:col-span-2">
            <h2 class="section-title">{{ __('Clicks over time') }}</h2>
            <div class="mt-3 h-56"><canvas id="viewsChart"></canvas></div>
        </section>
        <section class="glass-card min-w-0">
            <h2 class="section-title">{{ __('Devices') }}</h2>
            @if ($stats['deviceChart']['data'] === [])
                <p class="py-6 text-center text-sm text-muted">{{ __('No clicks in this period.') }}</p>
            @else
                <div class="mt-3 h-56"><canvas id="deviceChart"></canvas></div>
            @endif
        </section>
    </div>

    {{-- three columns of equal height: links, countries, and the two "where from" cards stacked --}}
    <div class="grid gap-3 lg:grid-cols-3">
        <section class="glass-card min-w-0">
            <h2 class="section-title">{{ __('Top links') }}</h2>
            <x-analytics.rank-list class="mt-3" :total="$stats['totalClicks']" :items="$stats['topLinks']->map(fn ($l) => ['label' => trim(($l->icon ? $l->icon.' ' : '').($l->title ?: $l->typeName())), 'value' => (int) $l->click_count, 'sub' => $l->url])" :empty="__('No link clicks yet.')" />
        </section>
        <section class="glass-card min-w-0">
            <h2 class="section-title">{{ __('Top countries') }}</h2>
            <x-analytics.rank-list class="mt-3" color="bg-emerald-500/70" :total="$stats['periodClicks']" :items="$stats['topCountries']->map(fn ($c) => ['label' => country_name($c->country), 'value' => (int) $c->clicks, 'flag' => $c->country])" :empty="__('No clicks in this period.')" />
        </section>
        <div class="grid min-w-0 content-start gap-3">
            <section class="glass-card min-w-0">
                <h2 class="section-title">{{ __('How visitors arrived') }}</h2>
                <x-analytics.rank-list class="mt-3" color="bg-violet-500/70" :items="$stats['sources']" :empty="__('No clicks in this period.')" />
                <p class="mt-2 text-xs text-muted">{!! __('QR codes made here and the story image count as “QR code”. Put :tag after the address on an NFC card to see taps on their own.', ['tag' => '<code>?src=nfc</code>']) !!}</p>
            </section>
            <section class="glass-card min-w-0">
                <h2 class="section-title">{{ __('Where they came from') }}</h2>
                <x-analytics.rank-list class="mt-3" color="bg-sky-500/70" :items="$stats['referrers']" :empty="__('No clicks in this period.')" />
            </section>
        </div>
    </div>

    <div>
        <section class="glass overflow-hidden rounded-2xl">
            <h2 class="section-title px-4 pb-2 pt-4">{{ __('Recent clicks') }}</h2>
            <ul class="divide-glass focus-inside max-h-96 overflow-y-auto" tabindex="0" aria-label="{{ __('Recent clicks') }}">
                @forelse ($stats['recentClicks'] as $click)
                    <li class="px-4 py-2">
                        <p class="truncate text-sm text-ink">{{ $click->bioLink->icon ?? '' }} {{ $click->bioLink ? ($click->bioLink->title ?: $click->bioLink->typeName()) : __('Removed link') }}</p>
                        <p class="flex items-center gap-1.5 truncate text-xs text-muted">
                            @if ($click->country){!! country_flag($click->country) !!}@endif
                            <span class="truncate">{{ \Hop\Bio\Http\Controllers\BioPageController::deviceName($click->device) }} · {{ $click->browser ?? __('Unknown') }} · {{ $click->clicked_at?->diffForHumans(null, true) }}</span>
                        </p>
                    </li>
                @empty
                    <li class="px-4 py-8 text-center text-sm text-muted">{{ __('No recent activity.') }}</li>
                @endforelse
            </ul>
        </section>
    </div>

    @push('scripts')
        <script nonce="{{ Vite::cspNonce() }}">
document.addEventListener('DOMContentLoaded', () => window.loadChart().then(() => {
            const viewsChartCtx = document.getElementById('viewsChart').getContext('2d');
            new Chart(viewsChartCtx, {
                type: 'line',
                data: {
                    labels: @json($stats['viewsChart']['labels']),
                    datasets: [{
                        label: @js(__('Link clicks')),
                        data: @json($stats['viewsChart']['data']),
                        borderColor: '#6366f1',
                        pointRadius: 0,
                        backgroundColor: 'rgba(99, 102, 241, 0.12)',
                        tension: 0.3,
                        fill: true
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                precision: 0
                            }
                        }
                    }
                }
            });
            const deviceChartCtx = document.getElementById('deviceChart')?.getContext('2d');
            if (!deviceChartCtx) return;
            new Chart(deviceChartCtx, {
                type: 'doughnut',
                data: {
                    labels: @json($stats['deviceChart']['labels']),
                    datasets: [{
                        data: @json($stats['deviceChart']['data']),
                        backgroundColor: ['#6366f1', '#10b981', '#f59e0b', '#0ea5e9'],
                        borderWidth: 0
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });
}));
        </script>
    @endpush
</x-app-layout>
