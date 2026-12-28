<?php

namespace App\Bio;

use App\Models\LinkHopToken;
use App\Models\User;
use Hop\Auth\Models\ApiToken;
use Hop\Bio\Contracts\ShortlinkCreator;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The bio package's ShortlinkCreator, backed by LinkHop's API. BioHop makes one
 * key per member on first use (scopes link:create and link:read, name "BioHop",
 * api_tokens.service = biohop, so it is not one of the keys a person may have)
 * and keeps it in bio_linkhop_tokens. A key revoked at the hub (401), or one
 * without a scope BioHop now needs (403), is deleted and replaced once and the
 * call retried. There is never more than one: see token() and forget().
 */
class LinkHopShortlinks implements ShortlinkCreator
{
    public const TOKEN_NAME = 'BioHop';

    public const SCOPES = ['link:create', 'link:read'];

    /** api_tokens.service of BioHop's keys: the hub lists them as made by BioHop. The column comes from a hub migration. */
    public const SERVICE = 'biohop';

    /** What keys made before that column got as rate_limit. A person's key never has it, so it also tells BioHop's old keys apart. */
    private const OLD_RATE_LIMIT = 300;

    /** "No limit of its own": the key follows the limits of the account. */
    private const RATE_LIMIT = 100;

    public function __construct(private readonly LinkHopClient $client) {}

    public function findOrCreate(Authenticatable $user, string $url, ?string $title = null): array
    {
        // Links to our own sites (hel.ink and the HOP apps) are kept as typed: no second short link on top.
        if (FamilyUrls::isFamily($url)) {
            return ['id' => null, 'url' => $url, 'short_url' => $url, 'reused' => true, 'family' => true];
        }

        return $this->withToken($user, fn (string $token) => $this->client->shorten($token, $url, $title));
    }

    /** @throws LinkHopUnavailable the editor then says LinkHop cannot be reached (BioShortlinkController::search) */
    public function search(Authenticatable $user, string $query = '', int $limit = 10): array
    {
        return $this->withToken($user, fn (string $token) => $this->client->search($token, $query, $limit));
    }

    /** @template T @param  callable(string): T  $call @return T */
    private function withToken(Authenticatable $user, callable $call): mixed
    {
        $userId = (int) $user->getAuthIdentifier();
        $token = $this->token($userId);
        try {
            return $call($token);
        } catch (LinkHopTokenRejected) {
            return $call($this->token($userId, $token));
        }
    }

    /**
     * The member's plain key, made now if there is none, if the hub revoked it, or if LinkHop refused it ($refused).
     * The row of the member is locked while it is made: two requests at once end up with the same key, and a key that
     * cannot be kept is not left behind in api_tokens.
     */
    private function token(int $userId, ?string $refused = null): string
    {
        if ($refused === null && ($token = $this->stored($userId)) !== null) {
            return $token;
        }

        return DB::transaction(function () use ($userId, $refused) {
            User::whereKey($userId)->lockForUpdate()->first();
            $token = $this->stored($userId);
            if ($token !== null && $token !== $refused) {
                return $token; // another request made it in the meantime
            }
            $this->forget($userId);
            $made = ApiToken::generate($userId, self::TOKEN_NAME, self::RATE_LIMIT, null, self::SCOPES);
            if (self::hasServiceColumn()) {
                $made['model']->forceFill(['service' => self::SERVICE])->save();
            }
            LinkHopToken::create(['user_id' => $userId, 'api_token_id' => $made['model']->id, 'token' => $made['plain_token']]);

            return $made['plain_token'];
        });
    }

    /** The key BioHop holds, or null when there is none that works. Brings a key from before the service column up to date. */
    private function stored(int $userId): ?string
    {
        $row = LinkHopToken::with('apiToken')->where('user_id', $userId)->first();
        $key = $row?->apiToken;
        if (! $key || ! $key->isValid()) {
            return null;
        }
        try {
            $plain = $row->token;
        } catch (DecryptException) {
            return null; // kept with another APP_KEY
        }
        $columns = $key->getAttributes();
        $old = array_filter([
            'rate_limit' => (int) $columns['rate_limit'] === self::OLD_RATE_LIMIT ? self::RATE_LIMIT : null,
            'service' => array_key_exists('service', $columns) && $columns['service'] === null ? self::SERVICE : null,
        ]);
        if ($old !== []) {
            $key->forceFill($old)->save();
        }

        return $plain;
    }

    /**
     * Drops the member's stored key and every other key BioHop ever made for them. A key a person made is never touched,
     * whatever its name.
     */
    public function forget(int $userId): void
    {
        $ids = LinkHopToken::where('user_id', $userId)->pluck('api_token_id');
        ApiToken::where('user_id', $userId)->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->whereKey($ids)->where('name', self::TOKEN_NAME))
            ->orWhere(fn (Builder $q) => $q->where('name', self::TOKEN_NAME)->where('rate_limit', self::OLD_RATE_LIMIT))
            ->when(self::hasServiceColumn(), fn (Builder $q) => $q->orWhere('service', self::SERVICE))
        )->delete();
        LinkHopToken::where('user_id', $userId)->delete();
    }

    private static function hasServiceColumn(): bool
    {
        return Schema::hasColumn('api_tokens', 'service');
    }
}
