import test from 'node:test';
import assert from 'node:assert/strict';
import { brandAddress, addressProblem } from '../../resources/js/brand-address.js';

const becomes = (brand, typed, url) => {
    assert.equal(brandAddress(brand, typed), url, `${brand}: ${typed}`);
    assert.equal(addressProblem(brand, typed), null, `${brand}: ${typed} is refused`);
    // what the field shows after leaving it is accepted too, and stays as it is
    assert.equal(brandAddress(brand, url), url);
    assert.equal(addressProblem(brand, url), null, `${brand}: ${url} is refused`);
};

test('phone and SMS buttons take a number, before and after the field turned it into an address', () => {
    becomes('phone', '+62 812-3456-7890', 'tel:+6281234567890');
    becomes('phone', '0062 812 3456 7890', 'tel:+6281234567890');
    becomes('phone', '1500123', 'tel:1500123');
    becomes('sms', '+1 (555) 010-9999', 'sms:+15550109999');
    for (const typed of ['0812 3456 7890', 'call me', '+62', 'https://example.com']) assert.equal(addressProblem('phone', typed), 'phone', typed);
});

test('a name becomes the address of the profile, with or without @ and with a dot in it', () => {
    becomes('instagram', '@kopi.senja', 'https://instagram.com/kopi.senja');
    becomes('instagram', 'kopi.senja', 'https://instagram.com/kopi.senja');
    becomes('x', 'ana', 'https://x.com/ana');
    becomes('tiktok', '@ana', 'https://tiktok.com/@ana');
    becomes('youtube', '@ana', 'https://youtube.com/@ana');
    becomes('line', '@kopisenja', 'https://line.me/R/ti/p/@kopisenja');
    becomes('bluesky', 'ana', 'https://bsky.app/profile/ana.bsky.social');
    becomes('bluesky', '@ana.example.com', 'https://bsky.app/profile/ana.example.com');
    becomes('mastodon', '@ana@mastodon.social', 'https://mastodon.social/@ana');
    becomes('reddit', 'r/kopi', 'https://reddit.com/r/kopi');
    becomes('cash-app', '$ana', 'https://cash.app/$ana');
    becomes('venmo', '@ana', 'https://venmo.com/u/ana');
    becomes('tumblr', 'ana', 'https://ana.tumblr.com');
    becomes('nostr', 'npub1abc', 'https://njump.me/npub1abc');
    becomes('medium', 'medium.com/@ana', 'https://medium.com/@ana');
    becomes('whatsapp', '+62 812 3456 7890', 'https://wa.me/6281234567890');
    becomes('signal', '+62 812 3456 7890', 'https://signal.me/#p/+6281234567890');
    becomes('email', 'ana@example.com', 'mailto:ana@example.com');
    becomes('email', 'mailto:ana@example.com?subject=Hi', 'mailto:ana@example.com?subject=Hi');
    becomes('github', 'github.com/ana', 'https://github.com/ana');
    becomes(null, 'example.com/a', 'https://example.com/a');
});

test('the real addresses of a platform are accepted, short links and other countries too', () => {
    const real = {
        whatsapp: ['https://chat.whatsapp.com/AbC123', 'https://wa.me/message/ABCDEF', 'https://whatsapp.com/channel/0029', 'https://api.whatsapp.com/send?phone=62812', 'https://wa.me/c/62812'],
        threads: ['https://www.threads.com/@ana', 'https://www.threads.net/@ana'],
        amazon: ['https://www.amazon.de/shop/ana', 'https://www.amazon.co.jp/dp/B0', 'https://www.amazon.com.br/dp/B0', 'https://amazon.in/dp/B0', 'https://amzn.to/3abc', 'https://amzn.eu/d/x', 'https://a.co/d/x'],
        'amazon-music': ['https://music.amazon.co.uk/artists/B0', 'https://music.amazon.de/albums/B0'],
        facebook: ['https://m.facebook.com/ana', 'https://web.facebook.com/ana', 'https://fb.watch/x', 'https://www.facebook.com/profile.php?id=1', 'https://fb.me/ana'],
        pinterest: ['https://pin.it/x', 'https://id.pinterest.com/ana', 'https://www.pinterest.co.uk/ana', 'https://www.pinterest.de/ana'],
        line: ['https://lin.ee/x', 'https://line.me/ti/p/~ana', 'https://page.line.me/ana'],
        linkedin: ['https://id.linkedin.com/in/ana', 'https://www.linkedin.com/school/x', 'https://www.linkedin.com/newsletters/x', 'https://lnkd.in/x', 'https://www.linkedin.com/pub/ana/1/2/3'],
        tiktok: ['https://vt.tiktok.com/x', 'https://vm.tiktok.com/x', 'https://www.tiktok.com/@ana/video/1'],
        reddit: ['https://redd.it/x', 'https://old.reddit.com/r/kopi', 'https://www.reddit.com/user/ana'],
        spotify: ['https://spotify.link/x', 'https://podcasters.spotify.com/pod/show/x', 'https://open.spotify.com/intl-de/artist/1'],
        soundcloud: ['https://on.soundcloud.com/x', 'https://m.soundcloud.com/ana'],
        youtube: ['https://m.youtube.com/@ana', 'https://youtube.com/shorts/x', 'https://youtu.be/x'],
        x: ['https://twitter.com/ana', 'https://mobile.twitter.com/ana'],
        discord: ['https://discord.com/invite/x', 'https://discord.com/users/1', 'https://discord.gg/x'],
        telegram: ['https://t.me/+AbC', 'https://t.me/joinchat/x', 'https://ana.t.me'],
        etsy: ['https://www.etsy.com/listing/1', 'https://anashop.etsy.com', 'https://www.etsy.com/de/shop/ana'],
        steam: ['https://store.steampowered.com/developer/x', 'https://s.team/p/x', 'https://steamcommunity.com/groups/x'],
        gumroad: ['https://ana.gumroad.com', 'https://ana.gumroad.com/l/x'],
        paypal: ['https://www.paypal.com/donate/?hosted_button_id=X', 'https://paypal.me/ana'],
        medium: ['https://ana.medium.com', 'https://blog.example.com/post'],
        substack: ['https://open.substack.com/pub/ana', 'https://letters.example.com'],
        bandcamp: ['https://ana.bandcamp.com/album/x', 'https://music.example.com'],
        notion: ['https://ana.notion.site/x'],
        github: ['https://ana.github.io', 'https://gist.github.com/ana/1'],
        appstore: ['https://apps.apple.com/id/app/x/id1'],
        'apple-music': ['https://music.apple.com/id/artist/x/1', 'https://itunes.apple.com/album/1'],
    };
    for (const [brand, list] of Object.entries(real)) for (const url of list) assert.equal(addressProblem(brand, url), null, `${brand}: ${url}`);
});

test('another site and the front page of a platform are not', () => {
    for (const [brand, url] of [['instagram', 'https://instagram.com.example.com/ana'], ['instagram', 'https://linktr.ee/ana'], ['paypal', 'https://paypal.example/ana'], ['amazon', 'https://amazon.example/x'], ['amazon', 'https://notamazon.de/x'], ['whatsapp', 'https://example.com/wa.me']]) {
        assert.equal(addressProblem(brand, url), 'site', url);
    }
    assert.equal(addressProblem('instagram', 'https://www.instagram.com/'), 'address');
    assert.equal(addressProblem('spotify', 'ana'), 'address');
    assert.equal(addressProblem('medium', '@ana'), 'address');
    assert.equal(addressProblem('whatsapp', '0812 3456'), 'phone');
    assert.equal(addressProblem('email', 'ana'), 'email');
    assert.equal(addressProblem('instagram', ''), null);
    assert.equal(addressProblem(undefined, 'anything'), null);
});

test('a Viber button takes a number and becomes a chat', () => {
    assert.equal(brandAddress('viber', '+62 812-3456-7890'), 'viber://chat?number=6281234567890');
    assert.equal(addressProblem('viber', '+62 812-3456-7890'), null);
    assert.equal(addressProblem('viber', 'viber://chat?number=6281234567890'), null);
    assert.equal(addressProblem('viber', 'studio'), 'address');
});
