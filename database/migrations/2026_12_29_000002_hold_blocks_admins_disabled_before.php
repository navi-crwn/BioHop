<?php

use App\Models\AbuseFlag;
use App\Support\Moderation;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Until now a block an admin switched off left no trace the owner's editor could see. The activity log knows them: a
 * block whose last admin action is "disable" and that is still off is held, and a page whose last mark by an admin
 * still shows keeps it. Anything the owner has changed since is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['hop_audit', 'abuse_flags', 'bio_flag_scopes', 'bio_links', 'bio_pages'] as $table) {
            if (! Schema::hasTable($table)) {
                return;
            }
        }
        foreach ($this->lastActions('block', ['disable', 'enable']) as $id => $action) {
            $block = $action === 'disable' ? BioLink::with('bioPage')->where('is_active', false)->find($id) : null;
            if ($block) {
                Moderation::hold($block);
                // whether it was on is not known any more; an admin who lifts the hold means it to come back
                DB::table('bio_flag_scopes')->where('flag_id', Moderation::standingLock('bio_link', $block->id)?->id)->update(['before' => 'on']);
            }
        }
        foreach ($this->lastActions('page', ['mark_nsfw', 'mark_sensitive', 'unmark_nsfw']) as $id => $action) {
            $level = ['mark_nsfw' => 'adult', 'mark_sensitive' => 'sensitive'][$action] ?? null;
            $page = $level ? BioPage::find($id) : null;
            if ($page && $page->content_warning === $level && ! Moderation::standingMark($page->id)) {
                Moderation::mark($page, $level);
                DB::table('bio_flag_scopes')->where('flag_id', Moderation::standingMark($page->id)?->id)->update(['before' => 'none']);
            }
        }
    }

    /** @return array<int, string> the last of these actions per item */
    private function lastActions(string $type, array $actions): array
    {
        return DB::table('hop_audit')->whereIn('target_type', $type === 'page' ? ['page', 'bio'] : [$type])->whereIn('action', $actions)
            ->orderBy('id')->pluck('action', 'target_id')->all();
    }

    public function down(): void
    {
        AbuseFlag::whereIn('action', [AbuseFlag::ACTION_HELD, AbuseFlag::ACTION_MARKED])->delete();
    }
};
