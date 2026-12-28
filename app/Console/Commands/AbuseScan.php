<?php

namespace App\Console\Commands;

use App\Bio\SafetyAdapter;
use App\Models\AbuseFlag;
use App\Models\BioFlagScope;
use App\Models\User;
use App\Support\HubAccounts;
use App\Support\Moderation;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Hop\Bio\Support\BioUploads;
use Hop\Bio\Support\EdgeCache;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * The bio half of LinkHop's abuse:scan: bio pages and blocks are scored with
 * hop/safety (same rules, same shared domain blacklist) plus BioHop's own shape
 * rules (App\Support\PhishingShape, through the UrlSafety adapter), offenders are
 * unpublished and repeat offenders suspended, findings go to the shared
 * abuse_flags table (LinkHop's; both apps and the hub read it).
 */
class AbuseScan extends Command
{
    protected $signature = 'abuse:scan
        {--since=2h : Only pages/blocks updated within this window (e.g. 30m, 2h, 7d)}
        {--full : Scan everything, ignoring --since}
        {--remote : Query Safe Browsing / URLhaus (default on for windowed scans, off for --full)}
        {--purge : Delete items disabled for abuse longer than safety.purge_after_days (never CSAM)}
        {--dry-run : Report only, change nothing}';

    public const LAST_RUN_KEY = 'abuse:scan:last_run';

    protected $description = 'Scan bio pages and blocks for spam/abuse; unpublish offenders and suspend repeat accounts';

    private bool $dryRun = false;

    private bool $remote = false;

    /** @var array<int, array{max: int, disabled: int}> */
    private array $owners = [];

    /** @var array<string, int> */
    private array $stats = ['scanned' => 0, 'flagged' => 0, 'disabled' => 0, 'suspended' => 0, 'purged' => 0, 'local only' => 0];

    /** Signals a dismissed finding never covers. */
    private const NEVER_DISMISSED = ['blacklisted', 'csam'];

    /** @var array<string, bool> addresses the outside services were asked about in this run */
    private array $lookedUp = [];

    /** @var array<string, array{score: int, signals: list<string>}> */
    private array $seen = [];

    /** @var array<int, string> */
    private array $notable = [];

    public function __construct(private readonly SafetyAdapter $safety)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        // One instance serves every run in a process: findings of an earlier run must not count again.
        [$this->owners, $this->notable, $this->lookedUp, $this->seen, $this->stats] = [[], [], [], [], array_map(fn () => 0, $this->stats)];
        $this->dryRun = (bool) $this->option('dry-run');
        $this->remote = $this->option('remote') || ! $this->option('full');
        $since = $this->option('full') ? null : $this->parseWindow((string) $this->option('since'));
        $this->safety->forgetBlacklist();
        $protected = $this->protectedUserIds();
        if (! $this->dryRun) {
            HubAccounts::retryPending();
        }

        $this->scanBioPages($since, $protected);
        $this->scanBioLinks($since, $protected);
        $this->suspendRepeatOffenders($protected);
        if ($this->option('purge')) {
            $this->purge();
        }

        $this->table(array_keys($this->stats), [array_values($this->stats)]);
        foreach (array_slice($this->notable, 0, 50) as $line) {
            $this->line('  '.$line);
        }
        if ($this->dryRun) {
            $this->warn('Dry run: nothing was changed.');
        } else {
            Cache::forever(self::LAST_RUN_KEY, [
                'at' => now()->toIso8601String(),
                'mode' => $this->option('full') ? 'full' : 'since '.$this->option('since'),
                'stats' => $this->stats,
            ]);
            if ($this->stats['disabled'] + $this->stats['suspended'] > 0) {
                Log::warning('abuse:scan took action', ['stats' => $this->stats, 'items' => array_slice($this->notable, 0, 50)]);
            }
        }

        return self::SUCCESS;
    }

    private function scanBioPages(?\DateTimeInterface $since, array $protected): void
    {
        // A draft with a fallback address still sends its visitors there, so that address is read too.
        $query = BioPage::query()->where(fn ($q) => $q->where('is_published', true)->orWhereNotNull('fallback_url'))->whereNotIn('user_id', $protected);
        $this->window($query, $since)->chunkById(200, function ($pages) {
            foreach ($pages as $page) {
                $destinations = $page->destinations();
                $text = '';
                if ($page->is_published) {
                    $text = implode(' ', array_filter([$page->slug, $page->title, $page->bio, $page->seo_title, $page->seo_description]));
                } elseif (AbuseFlag::locks('bio_page', $page->id) || ! $destinations = array_intersect_key($destinations, ['fallback_url' => 1])) {
                    continue;
                }
                $parts = [$this->part(null, $text)];
                foreach ($destinations as $url) {
                    $parts[] = $this->part($url);
                }
                $this->judge('bio_page', $page->id, $page->user_id, $parts, $this->sum(...), '/b/'.$page->slug, function () use ($page) {
                    $page->forceFill(['is_published' => false])->save();
                });
            }
        });
    }

    private function scanBioLinks(?\DateTimeInterface $since, array $protected): void
    {
        $query = BioLink::query()->with('bioPage:id,user_id,slug')->where('is_active', true)
            ->whereHas('bioPage', fn ($q) => $q->whereNotIn('user_id', $protected));
        $this->window($query, $since)->chunkById(500, function ($blocks) {
            foreach ($blocks as $block) {
                $destinations = $block->destinations();
                $main = isset($destinations['url']) ? 'url' : (isset($destinations['embed_url']) ? 'embed_url' : null);
                $text = implode(' ', array_filter([
                    $block->title, $block->description,
                    strip_tags((string) $block->content), strip_tags((string) $block->html_content),
                ]));
                // The text is read together with the main address; every other address (rules, app stores, variants, links in the text) by itself.
                $parts = [$this->part($main ? $destinations[$main] : null, $text)];
                foreach (array_unique(array_diff_key($destinations, [(string) $main => 1])) as $url) {
                    $parts[] = $this->part($url);
                }
                $worst = collect($parts)->sortByDesc('score')->first();
                $summary = '/b/'.$block->bioPage?->slug.' block #'.$block->id.' -> '.($this->safety->host($worst['score'] > 0 ? $worst['url'] : $parts[0]['url']) ?? $block->type);
                $this->judge('bio_link', $block->id, $block->bioPage?->user_id, $parts, $this->worst(...), $summary, function () use ($block) {
                    $block->forceFill(['is_active' => false])->save();
                });
            }
        });
    }

    /**
     * One address (or text) with what the rules say about it. An address seen before in this run is not looked up again, and
     * after `bio.scan_remote_lookups` different addresses the outside services are left alone: the rest is read with the
     * local rules, blacklist and feeds only.
     *
     * @return array{url: ?string, score: int, signals: list<string>}
     */
    private function part(?string $url, string $text = ''): array
    {
        $remote = $this->remote && $url !== null;
        if ($remote && ! isset($this->lookedUp[$url])) {
            if (count($this->lookedUp) >= (int) config('bio.scan_remote_lookups', 500)) {
                $remote = false;
                $this->stats['local only']++;
            } else {
                $this->lookedUp[$url] = true;
            }
        }
        if ($text !== '') {
            return ['url' => $url] + $this->safety->assess($url, $text, $remote);
        }
        $key = ($remote ? 'r ' : 'l ').$url;
        if (! isset($this->seen[$key])) {
            $this->seen = array_slice($this->seen, -5000, null, true); // a full scan of many pages must not keep every address
            $this->seen[$key] = $this->safety->assess($url, '', $remote);
        }

        return ['url' => $url] + $this->seen[$key];
    }

    /**
     * Record a finding and disable the subject when the score is high enough.
     *
     * @param  list<array{url: ?string, score: int, signals: list<string>}>  $parts
     * @param  callable(array): array{score: int, signals: list<string>}  $total
     */
    private function judge(string $type, int $id, ?int $userId, array $parts, callable $total, string $summary, callable $disable): void
    {
        $this->stats['scanned']++;
        if ($total($parts)['score'] < 10) {
            return;
        }
        $parts = array_values(array_filter($parts, fn ($part) => $part['score'] > 0));
        $flags = AbuseFlag::where('subject_type', $type)->where('subject_id', $id)->whereIn('action', [AbuseFlag::ACTION_FLAGGED, AbuseFlag::ACTION_DISABLED])->get();
        $dismissed = $this->scoped($flags->where('status', AbuseFlag::STATUS_DISMISSED), $parts);
        // An admin dismissed a finding: that holds for the addresses and signals it was about, not for what was added since. A
        // blacklisted domain and csam are looked at every time.
        $fresh = array_values(array_filter($parts, fn ($part) => ! $this->covered($part, $dismissed)));
        $left = array_values(array_filter($parts, fn ($part) => ! $this->covered($part, $dismissed) || array_intersect($part['signals'], self::NEVER_DISMISSED) !== []));
        $result = $total($left);
        $score = $result['score'];
        if ($score < 10) {
            return;
        }
        $isCsam = in_array('csam', $result['signals'], true);
        // Never store full URLs for CSAM hits; the summary is slug/domain only.
        $label = ($isCsam ? '[CSAM] ' : '').$summary.' ['.implode(',', $result['signals']).'] score '.$score;
        $shouldDisable = $score >= (int) config('safety.thresholds.disable', 60);
        // What an admin has already dismissed can switch the item off again, but does not count against the person.
        if ($userId && $fresh !== []) {
            $this->owners[$userId]['max'] = max($this->owners[$userId]['max'] ?? 0, $total($fresh)['score']);
            $this->owners[$userId]['disabled'] = ($this->owners[$userId]['disabled'] ?? 0) + ($shouldDisable ? 1 : 0);
        }
        if (! $shouldDisable) {
            $known = $this->scoped($flags->where('status', '!=', AbuseFlag::STATUS_DISMISSED), $parts);
            if (array_filter($left, fn ($part) => ! $this->covered($part, $known)) !== []) {
                $this->stats['flagged']++;
                $this->notable[] = 'REVIEW '.$label;
                $this->record($type, $id, $userId, $result, AbuseFlag::ACTION_FLAGGED, $summary, $left);
            }

            return;
        }
        $this->stats['disabled']++;
        $this->notable[] = 'DISABLED '.$label;
        if (! $this->dryRun) {
            $disable();
        }
        $this->record($type, $id, $userId, $result, AbuseFlag::ACTION_DISABLED, $summary, $left);
    }

    /**
     * The findings with the addresses they are about. One from before these were written down gets the addresses that are
     * there now, so from here on it covers no others.
     *
     * @return list<array{signals: list<string>, destinations: list<string>}>
     */
    private function scoped(Collection $flags, array $parts): array
    {
        $scopes = $flags->isEmpty() ? collect() : BioFlagScope::whereIn('flag_id', $flags->pluck('id'))->get()->keyBy('flag_id');

        return $flags->map(function (AbuseFlag $flag) use ($scopes, $parts) {
            $scope = $scopes[$flag->id]->destinations ?? null;
            if ($scope === null) {
                $scope = Moderation::hashes(array_filter(array_column($parts, 'url')));
                $this->dryRun || Moderation::note($flag, array_filter(array_column($parts, 'url')));
            }

            return ['signals' => $flag->signals ?? [], 'destinations' => $scope];
        })->values()->all();
    }

    private function covered(array $part, array $findings): bool
    {
        foreach ($findings as $finding) {
            if (array_diff($part['signals'], $finding['signals']) === []
                && ($part['url'] === null || in_array(Moderation::hashes([$part['url']])[0], $finding['destinations'], true))) {
                return true;
            }
        }

        return false;
    }

    /** A block is as bad as its worst address: ten harmless shop links do not add up to an offence. */
    private function worst(array $parts): array
    {
        return ['score' => max([0, ...array_column($parts, 'score')]), 'signals' => array_values(array_unique(array_merge([], ...array_column($parts, 'signals'))))];
    }

    /** A page's text and its few addresses count together, as they always did, and never for less than the worst of them. */
    private function sum(array $parts): array
    {
        $worst = $this->worst($parts);
        $weights = config('safety.weights', []);

        return ['score' => max($worst['score'], array_sum(array_map(fn ($s) => (int) ($weights[$s] ?? 0), $worst['signals'])))] + $worst;
    }

    private function suspendRepeatOffenders(array $protected): void
    {
        $scoreLimit = (int) config('safety.thresholds.suspend_user', 100);
        $countLimit = (int) config('safety.suspend_after_disabled_items', 3);
        foreach ($this->owners as $userId => $o) {
            if (in_array($userId, $protected, true) || (($o['max'] ?? 0) < $scoreLimit && ($o['disabled'] ?? 0) < $countLimit)) {
                continue;
            }
            $user = User::find($userId);
            if (! $user || $user->isSuspended()) {
                continue;
            }
            // Someone with a role is never suspended here; the hub may know a role this app does not.
            if ($user->roleNames() !== [] || (! $this->dryRun
                && HubAccounts::suspend($user, "abuse scan: max score {$o['max']}, {$o['disabled']} items disabled") === HubAccounts::PROTECTED)) {
                $this->reviewProtected($user, $o);

                continue;
            }
            $this->stats['suspended']++;
            $this->notable[] = "SUSPENDED user #{$user->id} {$user->email} (max score {$o['max']}, {$o['disabled']} items disabled)";
            $this->record('user', $user->id, $user->id, ['score' => $o['max'], 'signals' => []], AbuseFlag::ACTION_SUSPENDED, $user->email);
            if ($this->dryRun) {
                continue;
            }
            // Their pages answer "not found" while the account is suspended, and work again when it is restored.
            EdgeCache::purgeSlugs(...BioPage::where('user_id', $user->id)->where('is_published', true)->pluck('slug'));
        }
    }

    /** A finding for an administrator to look at, once, instead of a suspension. */
    private function reviewProtected(User $user, array $o): void
    {
        if (AbuseFlag::where('subject_type', 'user')->where('subject_id', $user->id)->where('status', AbuseFlag::STATUS_OPEN)->exists()) {
            return;
        }
        $this->stats['flagged']++;
        $this->notable[] = "REVIEW user #{$user->id} holds a role, not suspended (max score {$o['max']}, {$o['disabled']} items disabled)";
        $this->record('user', $user->id, $user->id, ['score' => $o['max'], 'signals' => []], AbuseFlag::ACTION_FLAGGED, 'Holds a role, not suspended');
    }

    private function purge(): void
    {
        $cutoff = now()->subDays((int) config('safety.purge_after_days', 30));
        AbuseFlag::whereIn('subject_type', ['bio_page', 'bio_link'])
            ->where('action', AbuseFlag::ACTION_DISABLED)
            ->where('status', '!=', AbuseFlag::STATUS_DISMISSED)
            ->where('created_at', '<', $cutoff)
            ->chunkById(200, function ($flags) {
                foreach ($flags as $flag) {
                    // CSAM evidence (metadata) must be retained for reporting.
                    if ($flag->isCsam()) {
                        continue;
                    }
                    $subject = match ($flag->subject_type) {
                        'bio_page' => BioPage::where('id', $flag->subject_id)->where('is_published', false)->first(),
                        'bio_link' => BioLink::where('id', $flag->subject_id)->where('is_active', false)->first(),
                        default => null,
                    };
                    if (! $subject) {
                        continue;
                    }
                    $this->stats['purged']++;
                    $this->notable[] = 'PURGED '.$flag->subject_type.' #'.$flag->subject_id.' '.$flag->summary;
                    if ($this->dryRun) {
                        continue;
                    }
                    if ($subject instanceof BioPage) {
                        $subject->removedByModeration = true;
                    }
                    $files = $subject instanceof BioPage ? BioUploads::ofPage($subject) : BioUploads::ofLink($subject);
                    $subject->delete();
                    if ($subject instanceof BioLink) {
                        Moderation::dropFromVersions($subject);
                    }
                    BioUploads::deleteUnused($files);
                    $flag->update(['action' => AbuseFlag::ACTION_PURGED]);
                }
            });
    }

    private function record(string $type, int $id, ?int $userId, array $result, string $action, string $summary, array $parts = []): void
    {
        if ($this->dryRun) {
            return;
        }
        $flag = AbuseFlag::create([
            'subject_type' => $type,
            'subject_id' => $id,
            'user_id' => $userId,
            'score' => $result['score'],
            'signals' => $result['signals'],
            'action' => $action,
            'status' => AbuseFlag::STATUS_OPEN,
            'summary' => mb_substr($summary, 0, 255),
        ]);
        if ($type !== 'user') {
            Moderation::note($flag, array_filter(array_column($parts, 'url')), 'on');
        }
    }

    private function window(Builder $query, ?\DateTimeInterface $since): Builder
    {
        return $since ? $query->where($query->getModel()->getTable().'.updated_at', '>=', $since) : $query;
    }

    private function parseWindow(string $value): \DateTimeInterface
    {
        if (! preg_match('/^(\d+)\s*([mhd])$/i', trim($value), $m)) {
            return now()->subHours(2);
        }

        return match (strtolower($m[2])) {
            'm' => now()->subMinutes((int) $m[1]),
            'h' => now()->subHours((int) $m[1]),
            'd' => now()->subDays((int) $m[1]),
        };
    }

    /**
     * The owner's content is never auto-actioned.
     *
     * @return array<int, int>
     */
    private function protectedUserIds(): array
    {
        $email = config('auth.superadmin_email');

        return $email ? User::where('email', $email)->pluck('id')->all() : [];
    }
}
