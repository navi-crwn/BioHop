{{-- A form with a file over post_max_size: PHP drops the whole body, and the request is refused before the web middleware picks the language. --}}
@php
    app()->setLocale(\App\Http\Middleware\SetLocale::fromRequest(request()));
@endphp
<x-hop::error-page code="413" :title="__('This file is too large')" :message="__('Nothing was sent. Go back and choose a smaller file.')" />
