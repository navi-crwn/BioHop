{{-- The sentences of the scripts in the member's language (resources/js/words.js); English needs none. --}}
@if (app()->getLocale() !== 'en')
<script type="application/json" id="script-words">{!! json_encode(\Hop\Bio\Support\ScriptWords::translated(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT) !!}</script>
@endif
