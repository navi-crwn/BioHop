<?php

namespace Hop\Bio\Http\Middleware;

use App\Http\Middleware\SetLocale;
use Closure;
use Hop\Bio\Support\UploadStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class UploadStorageGate
{
    public function handle(Request $request, Closure $next)
    {
        $qr = $request->input('qr_settings', []);
        if (is_string($qr)) {
            $qr = json_decode($qr, true);
        }
        $hasUpload = $request->allFiles() !== [] || str_contains((string) $request->route()?->getName(), 'upload-')
            || (is_array($qr) && str_starts_with((string) ($qr['image'] ?? ''), 'data:image'));
        if ($request->isMethod('GET') || ! $hasUpload) {
            return $next($request);
        }
        // One counter per account for every way a file comes in: the upload addresses and a picture sent along with a page.
        if (! $this->hit((int) $request->user()?->id)) {
            app()->setLocale(SetLocale::fromRequest($request)); // this can run before the language is set
            $wait = RateLimiter::availableIn('bio-upload:'.$request->user()?->id);
            $message = __('Too many uploads in a short time. Try again in :minutes minutes.', ['minutes' => max(1, (int) ceil($wait / 60))]);

            return $request->expectsJson() || str_contains((string) $request->route()?->getName(), 'upload-')
                ? response()->json(['success' => false, 'code' => 'too_many_uploads', 'message' => $message], 429, ['Retry-After' => (string) $wait])
                : back()->withInput($request->except(['avatar', 'qr_settings']))->withErrors(['avatar' => $message]);
        }
        // A filesystem lock serialises PHP workers sharing this local upload disk.
        $lock = @fopen(storage_path('framework/bio-upload.lock'), 'c');
        try {
            if (! $lock || ! flock($lock, LOCK_EX) || ! app(UploadStorage::class)->available(max(0, (int) $request->server('CONTENT_LENGTH')))) {
                return response()->json([
                    'success' => false,
                    'code' => 'storage_unavailable',
                    'message' => __('Uploads are temporarily paused because server storage is low or unavailable. Please try again later.'),
                ], 507, ['Retry-After' => '60']);
            }

            return $next($request);
        } finally {
            if (is_resource($lock)) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    private function hit(int $userId): bool
    {
        return (bool) RateLimiter::attempt('bio-upload:'.$userId, max(1, (int) config('bio.upload_rate', 120)), fn () => true, 600);
    }
}
