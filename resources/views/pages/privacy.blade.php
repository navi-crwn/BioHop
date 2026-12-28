<x-info-page title="Privacy" lead="What BioHop keeps, and what it does not. The privacy policy for every HOP app is at hel.ink/privacy.">
    <div class="mb-6 rounded-2xl border border-violet-500/30 bg-violet-50/50 p-4 text-sm text-violet-900 dark:border-violet-500/20 dark:bg-violet-950/20 dark:text-violet-200">
        <p class="font-semibold">{{ __('Master HOP Privacy Policy') }}</p>
        <p class="mt-1">{!! __('This policy explains BioHop-specific data processing. It operates alongside the Master HOP Privacy Policy at <a href="https://hel.ink/privacy" class="underline font-medium">hel.ink/privacy</a>. Both documents govern your data protection rights across the HOP ecosystem.') !!}</p>
    </div>

    <h2>{{ __('When someone visits a bio page') }}</h2>
    <p>{{ __('We count the view and the clicks on each block. For a click we keep the time, the country, the device and browser type and the referring site for 30 days. To avoid counting a visitor twice we keep a keyed hash of the IP address, never the address itself. The hash of the same address is different every day.') }}</p>
    @if ($services = \App\Support\OutsideLookups::hosts())
        <p>{{ __('The country is worked out on our own server: Cloudflare names it when it passes the visit on, or we look it up in a file on the server. When neither knows it, the visitor\'s IP address is sent to a location service: :services.', ['services' => implode(', ', $services)]) }}</p>
    @else
        <p>{{ __('The country is worked out on our own server: Cloudflare names it when it passes the visit on, or we look it up in a file on the server. No location service receives a visitor\'s IP address.') }}</p>
    @endif
    <p>{{ __('A click sets a cookie with a random number for one year. It is used only to avoid counting the same visitor twice.') }}</p>
    <h2>{{ __('Pixels you add') }}</h2>
    <p>{{ __('A page owner can add Google Analytics, Google Tag Manager, Facebook Pixel or TikTok Pixel to their page. The page owner chooses to add them and is responsible for them; BioHop only provides the platform. They load only after the visitor agrees, and the data goes to those services under their own policies. BioHop does not receive that data.') }}</p>
    <h2>{{ __('Sign-up forms') }}</h2>
    <p>{{ __('What a visitor sends with a sign-up form (a name, an email address, a phone number) is kept for the page owner. The owner sets how long, from 1 to 365 days (90 unless changed), and can download and delete the entries. They are deleted with the page or the account. With each entry we keep a keyed hash of the visitor\'s IP address to stop misuse.') }}</p>
    <p>{{ __('A page owner can also have each new entry sent to an address of their own. We keep a log of these deliveries, with the entry, for 7 days.') }}</p>
    <h2>{{ __('Your page') }}</h2>
    <p>{{ __('The blocks, images and settings you add, tied to your HOP ID. The account itself (email, password, two-factor) is kept by the hub.') }}</p>
    <p>{{ __('When a page is deleted or renamed, its address is kept with your account number for 90 days, so nobody else can take it.') }}</p>
    <h2>{{ __('Report a page') }}</h2>
    <p>{{ __('A report about a page is kept with the reason, your email address and your IP address, so that we can handle it and stop misuse of the form.') }}</p>
    <h2>{{ __('What we never do') }}</h2>
    <ul>
        <li>{{ __('No ads and no trackers of our own.') }}</li>
        <li>{{ __('We do not sell data, and we do not share it with anyone, except what a page owner\'s own pixel sends to its provider after a visitor agrees (see "Pixels you add") and the form entries a page owner has sent to their own address (see "Sign-up forms").') }}</li>
    </ul>
    <h2>{{ __('Your data') }}</h2>
    <p>{!! __('Export your page from BioHop\'s settings, and download or delete your account at <a href=":url">HOP ID</a>. Deleting the account deletes your pages too.', ['url' => \App\Models\User::hubUrl('settings')]) !!}</p>
    @if ($feedbackPolicy = \App\Support\Feedback::privacyUrl())
        <p>{!! __('The Feedback link opens a form on the HOP ID site this app is connected to. This app receives nothing from that form; what the form stores and for how long is described in the :link.', ['link' => '<a href="'.e($feedbackPolicy).'" rel="noopener">'.e(__('HOP ID privacy policy')).'</a>']) !!}</p>
    @endif
    <p>{!! with_support_address(__('The full policy: <a href="https://hel.ink/privacy">hel.ink/privacy</a>. Questions or deletion requests: <!--email_off--><a href="mailto:support@hel.ink">support@hel.ink</a><!--/email_off-->.')) !!}</p>
</x-info-page>
