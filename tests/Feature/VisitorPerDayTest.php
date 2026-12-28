<?php

use App\Models\User;
use App\Support\VisitorHash;
use Hop\Bio\Models\BioPage;
use Illuminate\Support\Facades\DB;

test('a visitor gets another hash every day, and statistics count old and new rows alike', function () {
    $page = BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'dailyhash', 'title' => 'D', 'is_published' => true]);
    $link = $page->links()->create(['type' => 'link', 'title' => 'L', 'url' => 'https://example.com', 'order' => 0, 'is_active' => true]);
    $this->travelTo(now()->setTime(10, 0));
    DB::table('bio_clicks')->insert(['bio_link_id' => $link->id, 'ip_address' => VisitorHash::make('203.0.113.7'), 'clicked_at' => now()->subDay()]);
    $link->incrementClicks();
    $hash = fn () => $link->recordClick(['ip_address' => '203.0.113.7'])->getRawOriginal('ip_address');
    [$first, $again] = [$hash(), $hash()];
    $this->travel(1)->days();
    $tomorrow = $hash();

    expect($again)->toBe($first)->and($tomorrow)->not->toBe($first)
        ->and([$first, $tomorrow])->not->toContain(VisitorHash::make('203.0.113.7'))
        ->and($first)->toHaveLength(40)->not->toContain('203.0.113');
    $this->actingAs($page->user)->get('/bio/dailyhash/analytics')->assertOk();
    expect($link->fresh()->click_count)->toBe(4)->and($link->clicks()->count())->toBe(4);
});
