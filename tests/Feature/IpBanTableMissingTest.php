<?php

use App\Models\IpBan;
use App\Models\User;
use Hop\Bio\Models\BioPage;
use Illuminate\Support\Facades\Schema;

/*
| INST-02 stopgap: on a hub without LinkHop the ip_bans table does not exist. Bio pages and the dashboard must still
| open (no 500); a ban is enforced again as soon as the table is there.
*/

test('pages open when the ip_bans table is missing', function () {
    $user = User::factory()->create();
    BioPage::create(['user_id' => $user->id, 'slug' => 'nobantable', 'title' => 'No table', 'is_published' => true]);
    Schema::drop('ip_bans');
    cache()->flush();

    $this->get('/b/nobantable')->assertOk();
    $this->actingAs($user)->get('/bio')->assertOk();
});

test('a ban still blocks when the table exists', function () {
    BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'banned', 'title' => 'Banned', 'is_published' => true]);
    IpBan::create(['ip_address' => '127.0.0.1', 'reason' => 'test', 'expires_at' => now()->addDay()]);
    cache()->flush();

    $this->get('/b/banned')->assertForbidden();
});
