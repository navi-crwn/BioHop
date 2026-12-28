<?php

/*
| Requests no form makes: a list where a text belongs, two people taking one address at the same moment, an address with
| letters a database takes for others. The answer is a refusal, never an error page.
*/

use App\Models\User;
use Hop\Bio\Models\BioPage;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->page = BioPage::create(['user_id' => $this->user->id, 'slug' => 'kopi-senja', 'title' => 'Kopi Senja', 'is_published' => true]);
});

/** The field names in the validation rules of a controller, so a new field is tried too. */
function ruleFields(string $controller): array
{
    preg_match_all("/^ {12}'([a-z_]+(?:\.(?:\*|[a-z_]+))*)' => /m", file_get_contents(base_path("packages/bio/src/Http/Controllers/$controller.php")), $m);

    return array_values(array_unique($m[1]));
}

test('a list instead of a text is refused in every field', function () {
    $link = $this->page->links()->create(['type' => 'text', 'title' => 'A', 'content' => 'Halo', 'is_active' => true, 'order' => 0]);
    $tries = [
        ['BioLinkController', 'POST', '/bio/kopi-senja/links', ['type' => 'carousel', 'title' => 'A']],
        ['BioLinkController', 'PUT', "/bio/links/{$link->id}", ['title' => 'A']],
        ['BioPageController', 'PUT', '/bio/kopi-senja', []],
        ['BioPageController', 'POST', '/bio', ['slug' => 'toko-satu', 'title' => 'T']],
        ['BioPageController', 'POST', '/bio/wizard', ['slug' => 'toko-dua', 'title' => 'T']],
        ['BioPageController', 'POST', '/bio/import', ['slug' => 'toko-tiga', 'linktree' => 'rina']],
    ];
    $broken = [];
    foreach ($tries as [$controller, $method, $path, $body]) {
        foreach ([...ruleFields($controller), 'slug', 'base_updated_at', 'content_version', 'create_key', 'current'] as $field) {
            foreach ([['x'], [['x' => ['y']]]] as $odd) {
                $data = $body;
                data_set($data, str_replace('*', '0', $field), $odd);
                $status = $this->json($method, $path, $data)->status();
                if ($status >= 500) {
                    $broken[] = "$method $path $field: $status";
                }
            }
        }
    }
    expect(array_values(array_unique($broken)))->toBe([]);
    $this->getJson('/bio/check-slug?slug[]=a&current[]=b')->assertOk()->assertJson(['available' => false]);
});

test('an address taken a moment ago is "taken", not an error', function (string $path, array $body) {
    // Somebody else saves the same address between the check and the write.
    BioPage::creating(function (BioPage $page) {
        if ($page->slug === 'warung-rina') {
            DB::table('bio_pages')->insert(['user_id' => User::factory()->create()->id, 'slug' => 'warung-rina', 'title' => 'Lain', 'created_at' => now(), 'updated_at' => now()]);
        }
    });
    $before = BioPage::where('user_id', $this->user->id)->count();

    $this->postJson($path, ['slug' => 'warung-rina', 'title' => 'Warung Rina'] + $body)->assertUnprocessable()
        ->assertJsonValidationErrors(['slug' => __('validation.unique', ['attribute' => __('validation.attributes.slug')])]);
    expect(BioPage::where('user_id', $this->user->id)->count())->toBe($before);
})->with([['/bio/wizard', ['links' => ['https://example.com']]], ['/bio', []]]);

test('two copies made at the same moment both get a page', function () {
    $this->page->links()->create(['type' => 'text', 'title' => 'A', 'content' => 'Halo', 'is_active' => true, 'order' => 0]);
    $once = false;
    BioPage::creating(function (BioPage $page) use (&$once) {
        if (! $once) {
            $once = true;
            DB::table('bio_pages')->insert(['user_id' => User::factory()->create()->id, 'slug' => $page->slug, 'title' => 'Lain', 'created_at' => now(), 'updated_at' => now()]);
        }
    });
    $this->post('/bio/kopi-senja/duplicate')->assertRedirect();

    $copy = BioPage::where('user_id', $this->user->id)->where('slug', '!=', 'kopi-senja')->sole();
    expect($copy->links()->count())->toBe(1);
});

test('the mark on a copy is in the member\'s language and fits', function () {
    $this->page->update(['title' => str_repeat('Kopi Senja ', 4)]);
    $this->withUnencryptedCookie('hop_lang', 'id')->post('/bio/kopi-senja/duplicate')->assertRedirect();
    $title = BioPage::where('slug', '!=', 'kopi-senja')->sole()->title;

    expect($title)->toEndWith(' (salinan)')->and(mb_strlen($title))->toBeLessThanOrEqual(BioPage::TITLE_MAX);
});

test('an address with other letters is no page', function (string $address) {
    // MariaDB finds "kopi-senja" for all of these (production runs on it).
    $this->get('/b/'.$address)->assertNotFound();
    $this->get("/b/$address/qr")->assertNotFound();
    $this->get("/b/$address/manifest.webmanifest")->assertNotFound();
    $this->post("/b/$address/view")->assertNotFound();
})->with(['kópi-senja', 'kopi-senja%20', 'kopi%2Dsenjá']);

test('every reason a link is refused for is in every language', function () {
    preg_match_all("/return '([^'\\n]+[.])';/", file_get_contents(base_path('vendor/hop/safety/src/LinkSafety.php')), $m);
    expect($m[1])->not->toBeEmpty();
    foreach (glob(lang_path('*.json')) as $file) {
        expect(json_decode(file_get_contents($file), true))->toHaveKeys($m[1]);
    }
});
