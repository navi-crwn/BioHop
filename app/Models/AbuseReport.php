<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * A public abuse report. The table is shared with LinkHop (helink_db), so the
 * HOP control panel sees reports from both apps. `source` says which app a report
 * is about (biohop for this app's form); LinkHop's migration adds the column.
 */
class AbuseReport extends Model
{
    protected $fillable = ['slug', 'url', 'email', 'reason', 'ip_address', 'status', 'source'];

    /**
     * A page got another address: the reports about it follow, or the moderators would look for the old address and
     * find nothing, or later the page of whoever has it then.
     */
    public static function followPage(string $from, string $to): void
    {
        if (! Schema::hasTable('abuse_reports') || ! Schema::hasColumn('abuse_reports', 'source')) {
            return;
        }
        $from = mb_strtolower($from);
        self::query()->where('source', 'biohop')
            ->where(fn ($q) => $q->whereRaw('LOWER(slug) = ?', [$from])
                ->orWhere(fn ($u) => $u->where(fn ($e) => $e->whereNull('slug')->orWhere('slug', ''))->where('url', 'like', '%/b/'.$from.'%')))
            ->get()->filter(fn (self $r) => $r->pageSlug() === $from)->each->update(['slug' => $to]);
    }

    /** The address the visitor reported: the form's slug, or the one in the pasted address (…/b/<slug>) when it is empty. */
    public function pageSlug(): string
    {
        $slug = (string) $this->slug;
        if ($slug === '' && preg_match('#/b/([A-Za-z0-9_-]+)#', (string) $this->url, $m)) {
            $slug = $m[1];
        }

        return mb_strtolower($slug);
    }
}
