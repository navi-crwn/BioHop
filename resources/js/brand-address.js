// The address behind a button of a known platform: what people type (a name, a phone number, an address without https)
// becomes a full address, and an address of another site is recognised. One table for both the field and the Save button.

// Every site of the platform, its short links too; subdomains count (id.linkedin.com, m.facebook.com). "amazon.*" is that
// name in every country. A platform that is not listed is not checked: Medium, Substack, Hashnode, Notion, Tumblr and
// Bandcamp pages can have an address of their own, and Mastodon has thousands of servers.
const SITES = {
    facebook: ['facebook.com', 'fb.com', 'fb.me', 'fb.watch', 'fb.gg'],
    instagram: ['instagram.com', 'instagr.am', 'ig.me'],
    x: ['x.com', 'twitter.com', 't.co'],
    threads: ['threads.com', 'threads.net'],
    tiktok: ['tiktok.com'],
    youtube: ['youtube.com', 'youtu.be'],
    'youtube-music': ['music.youtube.com'],
    linkedin: ['linkedin.com', 'lnkd.in'],
    pinterest: ['pinterest.*', 'pin.it'],
    snapchat: ['snapchat.com'],
    reddit: ['reddit.com', 'redd.it'],
    bluesky: ['bsky.app', 'bsky.social'],
    whatsapp: ['whatsapp.com', 'wa.me', 'wa.link'],
    telegram: ['t.me', 'telegram.me', 'telegram.dog'],
    messenger: ['m.me', 'messenger.com', 'facebook.com'],
    discord: ['discord.gg', 'discord.com', 'discordapp.com'],
    signal: ['signal.me', 'signal.group', 'signal.art'],
    line: ['line.me', 'lin.ee'],
    slack: ['slack.com'],
    spotify: ['spotify.com', 'spotify.link', 'spoti.fi'],
    'apple-music': ['music.apple.com', 'itunes.apple.com'],
    'apple-podcasts': ['podcasts.apple.com', 'itunes.apple.com'],
    'amazon-music': ['music.amazon.*', 'amazon.*', 'amzn.to', 'amzn.eu', 'amzn.asia'],
    soundcloud: ['soundcloud.com', 'soundcloud.app.goo.gl'],
    twitch: ['twitch.tv'],
    kick: ['kick.com'],
    vimeo: ['vimeo.com'],
    github: ['github.com', 'github.io'],
    gitlab: ['gitlab.com', 'gitlab.io'],
    'dev-to': ['dev.to'],
    'stack-overflow': ['stackoverflow.com', 'stackexchange.com'],
    dribbble: ['dribbble.com', 'drbl.in'],
    behance: ['behance.net', 'be.net'],
    figma: ['figma.com'],
    artstation: ['artstation.com'],
    unsplash: ['unsplash.com'],
    vsco: ['vsco.co'],
    flickr: ['flickr.com', 'flic.kr'],
    amazon: ['amazon.*', 'amzn.to', 'amzn.eu', 'amzn.asia', 'amzn.in', 'a.co'],
    etsy: ['etsy.com', 'etsy.me'],
    fiverr: ['fiverr.com', 'fvrr.co'],
    paypal: ['paypal.com', 'paypal.me'],
    venmo: ['venmo.com'],
    'cash-app': ['cash.app'],
    patreon: ['patreon.com'],
    'ko-fi': ['ko-fi.com'],
    'buy-me-a-coffee': ['buymeacoffee.com', 'coff.ee'],
    gofundme: ['gofundme.com', 'gofund.me'],
    kickstarter: ['kickstarter.com', 'kck.st'],
    trello: ['trello.com'],
    calendly: ['calendly.com'],
    steam: ['steamcommunity.com', 'steampowered.com', 's.team'],
    letterboxd: ['letterboxd.com', 'boxd.it'],
    goodreads: ['goodreads.com'],
    appstore: ['apps.apple.com', 'itunes.apple.com'],
    'google-play': ['play.google.com'],
    gumroad: ['gumroad.com', 'gum.co'],
    deezer: ['deezer.com', 'deezer.page.link'],
    tidal: ['tidal.com'],
    xing: ['xing.com'],
};

// What a bare name becomes. "dots": a name of this platform may have a dot in it ("kopi.senja").
const NAMES = {
    instagram: { to: 'https://instagram.com/', dots: true },
    x: { to: 'https://x.com/' },
    threads: { to: 'https://threads.net/@', dots: true },
    tiktok: { to: 'https://tiktok.com/@', dots: true },
    snapchat: { to: 'https://snapchat.com/add/', dots: true },
    telegram: { to: 'https://t.me/' },
    line: { to: 'https://line.me/R/ti/p/@', dots: true },
    bluesky: { to: 'https://bsky.app/profile/', dots: true },
    facebook: { to: 'https://facebook.com/', dots: true },
    youtube: { to: 'https://youtube.com/@', dots: true },
    messenger: { to: 'https://m.me/', dots: true },
    linkedin: { to: 'https://linkedin.com/in/' },
    pinterest: { to: 'https://pinterest.com/' },
    reddit: { to: 'https://reddit.com/u/' },
    twitch: { to: 'https://twitch.tv/' },
    github: { to: 'https://github.com/' },
    gitlab: { to: 'https://gitlab.com/' },
    soundcloud: { to: 'https://soundcloud.com/' },
    discord: { to: 'https://discord.gg/' },
    venmo: { to: 'https://venmo.com/u/' },
    tumblr: { to: 'https://', after: '.tumblr.com' },
    bandcamp: { to: 'https://', after: '.bandcamp.com' },
    nostr: { to: 'https://njump.me/' },
};

const EMAIL = /^[\w.+-]+@[\w-]+(\.[\w-]+)*\.[a-z]{2,}$/i;

const digitsOf = (value) => value.replace(/[\s\-().]/g, '').replace(/^00/, '+');

function hostOf(url) {
    try {
        const u = new URL(url);
        return /^https?:$/.test(u.protocol) ? u.hostname.toLowerCase() : '';
    } catch (e) {
        return '';
    }
}

function isOn(host, site) {
    if (!site.endsWith('.*')) return host === site || host.endsWith('.' + site);
    const name = site.slice(0, -2).replace(/\./g, '\\.');
    return new RegExp(`(^|\\.)${name}\\.((com?|net|org)\\.)?[a-z]{2,3}$`).test(host);
}

/** What was typed, as a full address where that is possible; otherwise as it was. */
export function brandAddress(brandId, typed) {
    const url = String(typed ?? '').trim();
    if (!url) return url;
    if (brandId === 'phone' || brandId === 'sms') {
        const number = digitsOf(url.replace(/^(tel|sms):/i, ''));
        return /^\+?\d+$/.test(number) ? (brandId === 'phone' ? 'tel:' : 'sms:') + number : url;
    }
    if (brandId === 'mastodon') {
        const who = url.match(/^@?([\w.]+)@([\w-]+(?:\.[\w-]+)+)$/);
        if (who) return `https://${who[2]}/@${who[1]}`;
    }
    const mail = url.replace(/^mailto:/i, '').trim();
    if (EMAIL.test(mail)) return 'mailto:' + mail;
    if (/^[a-z]+:/i.test(url)) return url;
    if (brandId === 'whatsapp' || brandId === 'signal') {
        const number = digitsOf(url);
        if (/^\+\d+$/.test(number)) return brandId === 'whatsapp' ? 'https://wa.me/' + number.slice(1) : 'https://signal.me/#p/' + number;
    }
    if (brandId === 'viber') {
        const number = digitsOf(url);
        if (/^\+?\d{7,15}$/.test(number)) return 'viber://chat?number=' + number.replace('+', '');
    }
    if (brandId === 'cash-app' && /^\$\w+$/.test(url)) return 'https://cash.app/' + url;
    if (brandId === 'reddit' && /^\/?(u|r|user)\//i.test(url)) return 'https://reddit.com/' + url.replace(/^\//, '');
    const names = NAMES[brandId];
    const name = url.replace(/^@/, '');
    if (names && /^[\w.-]+$/.test(name) && (names.dots || !name.includes('.')) && !(SITES[brandId] || []).some((s) => isOn(name.toLowerCase(), s))) {
        const full = brandId === 'bluesky' && !name.includes('.') ? name + '.bsky.social' : name;
        return names.to + full + (names.after || '');
    }
    return /[./]/.test(url) && !url.startsWith('@') ? 'https://' + url : url;
}

/** Why this cannot be the address of that button: 'phone', 'email', 'address' or 'site' (another site); null when it can. */
export function addressProblem(brandId, typed) {
    const url = brandAddress(brandId, typed);
    if (!brandId || !url) return null;
    // with the country code, or a short service number ("1500123") that has none
    if (brandId === 'phone' || brandId === 'sms') return /^(tel|sms):(\+\d{7,15}|[1-9]\d{2,7})$/.test(url) ? null : 'phone';
    if (brandId === 'email') return EMAIL.test(url.replace(/^mailto:/i, '').split('?')[0]) ? null : 'email';
    const sites = SITES[brandId];
    if (!sites) return /^[a-z][a-z0-9+.-]*:/i.test(url) ? null : 'address';
    const host = hostOf(url);
    if (!host.includes('.')) return ['whatsapp', 'signal'].includes(brandId) ? 'phone' : 'address';
    const site = sites.find((s) => isOn(host, s));
    if (!site) return 'site';
    // the front page of a platform is nobody's profile; a name in front of it can be ("studio.gumroad.com")
    const { pathname, search, hash } = new URL(url);
    return pathname.length > 1 || search || hash || host.replace(/^www\./, '') !== site ? null : 'address';
}
