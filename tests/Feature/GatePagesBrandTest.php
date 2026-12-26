<?php

use App\Models\User;
use Hop\Bio\Models\BioPage;

/*
| BH2-05: the password gate, the content-warning gate and the "page not found" page share one look: the page's own
| picture and name on top, "Powered by BioHop" below, one button colour. No "HEL.ink" logo on a BioHop page.
*/

function gatePage(array $attrs): BioPage
{
    return BioPage::create(array_merge(['user_id' => User::factory()->create()->id, 'title' => 'Rina Bakery', 'is_published' => true], $attrs));
}

test('the password gate shows the page, translated, with the family button', function () {
    gatePage(['slug' => 'lockedbakery', 'password_enabled' => true, 'password' => bcrypt('secret')]);

    $html = $this->get('/b/lockedbakery?lang=id')->assertOk()->getContent();
    expect($html)->toContain('class="gate-page"')->toContain('Rina Bakery')->toContain('Dilindungi kata sandi')->toContain('Didukung oleh BioHop')
        ->toContain('#6366f1')->not->toContain('HEL<span class="logo-dot">')->not->toContain('#fbbf24');
    // the Show button is wired once the script runs, not only from inside its own handler
    expect($html)->toMatch("#}\\s*document.getElementById\\('toggle-btn'\\).addEventListener\\('click', togglePassword\\);\\s*</script>#");
});

test('the content warning gate shows the page name, the same footer and button colour', function () {
    gatePage(['slug' => 'adultbakery', 'is_adult_content' => true, 'content_warning' => 'adult', 'avatar_url' => 'avatars/x.jpg']);

    $html = $this->get('/b/adultbakery')->assertOk()->getContent();
    expect($html)->toContain('class="gate-page"')->toContain('Rina Bakery')->toContain('Powered by BioHop')
        ->not->toContain('#dc2626 0%')
        // an adult page's picture waits until the visitor confirms
        ->not->toContain('avatars/x.jpg');
});

test('the bio "page not found" page uses the same colours and plain buttons', function () {
    $html = $this->get('/b/nosuchbakery')->assertNotFound()->getContent();
    expect($html)->toContain('from-slate-950')->not->toContain('via-indigo-900')
        ->toContain('Back to homepage')->toContain('Make your own page')->not->toContain('Create Your Bio Page');
});
