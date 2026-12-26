{{-- BH2-05: the password and content-warning gates open with the page itself (its picture and name), not with a
     product logo; the same "Powered by BioHop" sits under both. An adult page's picture waits until the visitor
     confirms. Inline styles: each gate page carries its own small stylesheet. --}}
@php
    $gateAvatar = $bioPage->avatar_url && ! ($hideAvatar ?? false) ? bio_media_url($bioPage->avatar_url) : null;
    $gateName = $bioPage->title ?: '/'.$bioPage->slug;
@endphp
<div class="gate-page" style="text-align: center; margin-bottom: 1.5rem;">
    @if ($gateAvatar)
        <img src="{{ $gateAvatar }}" alt="" width="64" height="64" style="display: block; width: 64px; height: 64px; margin: 0 auto 0.6rem; border-radius: 50%; object-fit: cover; border: 2px solid rgba(255,255,255,.15);">
    @else
        <span aria-hidden="true" style="display: flex; width: 64px; height: 64px; margin: 0 auto 0.6rem; border-radius: 50%; align-items: center; justify-content: center; background: rgba(99,102,241,.25); color: #fff; font-size: 1.5rem; font-weight: 700;">{{ mb_strtoupper(mb_substr(ltrim($gateName, '/'), 0, 1)) }}</span>
    @endif
    <p style="color: #fff; font-size: 1.1rem; font-weight: 700; line-height: 1.3;">{{ $gateName }}</p>
    <p style="margin-top: 0.15rem; color: rgba(255,255,255,.5); font-size: 0.8rem;">{{ public_host() }}/b/{{ $bioPage->slug }}</p>
</div>
