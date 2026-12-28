{{-- The page address rule in the browser, from the same settings the server uses (BioLimits), so a short or wrong address is
     named while it is typed: bioSlug.problem('kopi') gives the sentence to show, or '' when only "is it free?" is left to ask. --}}
@php $slugMin = \App\Support\BioLimits::slugMin(auth()->user()); @endphp
<script nonce="{{ Vite::cspNonce() }}">
window.bioSlug = {
    min: {{ $slugMin }},
    clean: (value) => String(value || '').trim().toLowerCase(),
    problem(value) {
        const slug = this.clean(value);
        if (slug === '') return '';
        // a hyphen just typed at the end is usually on its way to the next word: only the length is said then
        if (!/^[a-z0-9]+(?:-[a-z0-9]+)*-?$/.test(slug)) return @js(\App\Support\BioLimits::slugFormatMessage());
        if (slug.length < this.min) return @js(__('Use at least :min letters or numbers.', ['min' => $slugMin]));
        return slug.endsWith('-') ? @js(\App\Support\BioLimits::slugFormatMessage()) : '';
    },
    // Asks the server whether the address is free: { available: true | false | null (no answer), message }.
    async check(value, current = '') {
        const problem = this.problem(value);
        if (problem !== '' || this.clean(value) === '') return { available: problem === '' ? null : false, message: problem };
        try {
            const res = await fetch(@js(route('bio.check-slug')) + '?slug=' + encodeURIComponent(this.clean(value)) + (current ? '&current=' + encodeURIComponent(current) : ''), { headers: { Accept: 'application/json' } });
            if (!res.ok) return { available: null, message: '' };
            const data = await res.json();
            return { available: !!data.available, message: data.message || '' };
        } catch (e) { return { available: null, message: '' }; }
    },
};
</script>
