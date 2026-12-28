<?php

use App\Models\User;
use Hop\Bio\Models\BioPage;
use Hop\Bio\Models\BioWebhookDelivery;
use Hop\Bio\Support\SafeFetch;
use Hop\Bio\Support\Webhooks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/*
| Addresses a member types and our server calls: the shared address space (100.64.0.0/10), test networks and IPv6
| addresses that carry a private IPv4 one are as private as 10.0.0.0/8.
*/

dataset('private addresses', [
    'shared address space' => 'https://100.64.0.1/x',
    'benchmark network' => 'https://198.18.0.1/x',
    'protocol assignments' => 'https://192.0.0.1/x',
    'IPv4 in IPv6' => 'https://[::ffff:10.0.0.1]/x',
    'NAT64 with a private address' => 'https://[64:ff9b::a00:1]/x',
    '6to4 with a private address' => 'https://[2002:a00:1::1]/x',
]);

test('fetching never calls a private network', function (string $url) {
    Http::fake();

    expect(fn () => SafeFetch::get($url))->toThrow(RuntimeException::class, 'Address not allowed');
    Http::assertNothingSent();
})->with('private addresses');

test('a webhook address on a private network is refused when saving and never called', function (string $url) {
    Http::fake();
    $user = User::factory()->create();
    $page = BioPage::create(['user_id' => $user->id, 'slug' => 'private-hook', 'title' => 'Hooks', 'is_published' => true]);

    $this->actingAs($user)->putJson(route('bio.update', $page), ['webhook_url' => $url])->assertStatus(422);

    // Saved before the rule existed: the delivery stops at the same check.
    $page->forceFill(['webhook_url' => $url, 'webhook_secret' => 'whsec_test'])->save();
    Webhooks::attempt($page->webhookDeliveries()->create(['uuid' => (string) Str::uuid(), 'event' => 'form.submitted', 'payload' => '{}', 'status' => 'pending']));
    expect(BioWebhookDelivery::first()->only('status', 'error'))->toBe(['status' => 'failed', 'error' => 'Address not allowed']);
    Http::assertNothingSent();
})->with('private addresses');
