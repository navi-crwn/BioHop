<?php

namespace App\Http\Controllers;

use App\Models\AbuseReport;
use App\Services\TurnstileService;
use App\Support\ClientNetwork;
use Hop\Safety\EncryptedNoteLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class AbuseReportController extends Controller
{
    public function __construct(private readonly TurnstileService $turnstile) {}

    public function create(Request $request): View
    {
        $slug = is_string($request->query('slug')) ? $request->query('slug') : '';
        $slug = preg_match('/^[A-Za-z0-9_-]{1,120}$/', $slug) ? $slug : '';

        return view('report-abuse', [
            'slug' => $slug,
            'url' => $slug !== '' ? public_url('b/'.$slug) : '',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // A reporter may paste the full address of an encrypted note. Its key is in the #fragment and nobody who
        // reads reports needs it, so it is cut before the text is validated, stored or flashed back into the session.
        $notes = new EncryptedNoteLink;
        foreach (['url', 'reason'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => $notes->scrub($request->input($field))]);
            }
        }
        if (! $this->turnstile->verify($request->input('cf-turnstile-response'), $request->ip())) {
            return back()
                ->withErrors(['turnstile' => __('Security verification failed, please try again.')])
                ->withInput();
        }
        $data = $request->validate([
            'slug' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_-]+$/'],
            'url' => ['nullable', 'url', 'max:500'],
            'email' => ['required', 'email', 'max:255'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        $ip = $request->ip();
        // The address stays whole in the report (an admin reads it); the limit counts the network it belongs to.
        $network = ClientNetwork::key($ip);
        $recent = AbuseReport::where('created_at', '>=', now()->subMinutes(30))
            ->when(str_ends_with($network, '/64'), fn ($q) => $q->where('ip_address', 'like', '%:%'), fn ($q) => $q->where('ip_address', $ip))
            ->pluck('ip_address')->filter(fn ($seen) => ClientNetwork::key($seen) === $network)->count();
        if ($recent >= 3) {
            return back()->withErrors(['reason' => __('Too many reports from your network, please try again later.')])->withInput();
        }
        // `source` tells the HOP control panel which app the report is about. The column is added by LinkHop's
        // migration (it owns the shared table), so a report made before that has run is saved without it.
        $source = Schema::hasColumn('abuse_reports', 'source') ? ['source' => 'biohop'] : [];
        AbuseReport::create([...$data, ...$source, 'ip_address' => $ip, 'status' => 'open']);

        return back()->with('status', __('Thank you. Your report was sent to the moderators.'));
    }
}
