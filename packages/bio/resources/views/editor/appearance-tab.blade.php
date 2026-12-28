<!-- Design tab: Header · Theme · Wallpaper · Text · Buttons · as sub-tabs; one section shows at a time, so no long scroll. -->
<div class="be-design" x-data="designTab()">
    <div class="be-design-nav">
    <div class="be-design-tabs" role="tablist" aria-label="{{ __('Design sections') }}" @keydown.arrow-right.prevent="step(1)" @keydown.arrow-left.prevent="step(-1)">
        <template x-for="s in sections" :key="s[0]">
            <button type="button" role="tab" :id="'design-tab-' + s[0]" :aria-selected="String(current === s[0])" :aria-controls="'design-' + s[0]" :tabindex="current === s[0] ? 0 : -1" :class="{ 'is-active': current === s[0] }" @click="select(s[0])" x-text="s[1]"></button>
        </template>
    </div>
        <a x-show="bioPage.is_published" :href="visitUrl()" target="_blank" rel="noopener" class="be-design-visit">{{ __('Preview as visitor') }} ↗</a>
    </div>
    <section class="be-sec" id="design-header" role="tabpanel" :aria-labelledby="'design-tab-header'" x-show="current === 'header'" x-cloak>
        <div class="be-sec-head">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 5h16v6H4zM4 15h16M4 19h10"/></svg>
            <span class="be-sec-title">{{ __('Header') }}</span>
            <span class="be-sec-hint" x-text="({classic:$tr('Classic'),hero:$tr('Hero'),banner:$tr('Banner'),cutout:$tr('Cutout')})[bioPage.header_layout || 'classic']"></span>
        </div>
        <div class="be-sec-body" id="design-header-body">
            <label class="form-label text-xs mb-2">{{ __('Layout') }}</label>
                <div class="be-heads" role="radiogroup" aria-label="{{ __('Header layout') }}">
                    <template x-for="h in [['classic',$tr('Classic')],['hero',$tr('Hero')],['banner',$tr('Banner')],['cutout',$tr('Cutout')]]" :key="h[0]">
                        <button type="button" role="radio" :aria-checked="(bioPage.header_layout || 'classic') === h[0]" @click="bioPage.header_layout = h[0]"
                                class="be-hp" :class="{ 'is-on': (bioPage.header_layout || 'classic') === h[0] }">
                            <span class="be-hp-pic" :data-head="h[0]"><i></i><b></b><u></u></span>
                            <span x-text="h[1]"></span>
                        </button>
                    </template>
                </div>
                <p class="text-xs editor-text-muted mt-2" x-show="!bioPage.avatar_url && ['hero','cutout'].includes(bioPage.header_layout)">{{ __('Hero and Cutout need a profile picture; until one is uploaded the page shows the classic header.') }}</p>
                <div x-show="bioPage.header_layout === 'banner'" class="mt-3">
                    <label class="form-label text-xs mb-1">{{ __('Cover picture') }}</label>
                    <input aria-label="{{ __('Upload cover picture') }}" type="file" accept="image/png,image/jpeg,image/gif,image/webp,image/bmp" class="hidden" x-ref="coverInput" @change="uploadCoverImage($event)">
                    <div class="flex items-center gap-2">
                        <button type="button" @click="$refs.coverInput.click()" class="btn btn-secondary text-sm py-2 flex-1">{{ __('Upload cover') }}</button>
                        @if (\Hop\Bio\Support\PixelHopMedia::enabled())
                        <button type="button" x-show="pixelhopAvailable()" @click="openPixelHop('cover')" class="btn btn-secondary text-sm py-2 flex-1">{{ __('Choose from PixelHop') }}</button>
                        @endif
                        <button type="button" x-show="bioPage.cover_image" @click="bioPage.cover_image = ''" class="btn btn-secondary text-sm py-2">{{ __('Remove') }}</button>
                    </div>
                    <template x-if="bioPage.cover_image">
                        <img :src="bioPage.cover_image.startsWith('/') || bioPage.cover_image.startsWith('http') ? bioPage.cover_image : '/storage/' + bioPage.cover_image" alt="{{ __('Cover') }}" class="mt-2 w-full h-16 object-cover rounded-lg">
                    </template>
                    <p class="text-xs editor-text-muted mt-1" x-show="!bioPage.cover_image">{{ __('Without a picture the banner uses the header color, or the button and title colors.') }}</p>
                </div>
            <div class="mt-4">
                <label class="form-label text-xs mb-2">{{ __('Profile picture shape') }}</label>
                <div class="flex items-center gap-2">
                    <button type="button" aria-label="{{ __('Circle') }}" @click="bioPage.avatar_shape = 'circle'" :class="bioPage.avatar_shape === 'circle' || !bioPage.avatar_shape ? 'ring-2 ring-blue-500 active' : ''" class="option-btn w-9 h-9 rounded-lg flex items-center justify-center" title="{{ __('Circle') }}"><svg class="w-4 h-4 editor-icon" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="10"/></svg></button>
                    <button type="button" aria-label="{{ __('Rounded') }}" @click="bioPage.avatar_shape = 'rounded'" :class="['rounded', 'rounded-sm'].includes(bioPage.avatar_shape) ? 'ring-2 ring-blue-500 active' : ''" class="option-btn w-9 h-9 rounded-lg flex items-center justify-center" title="{{ __('Rounded') }}"><svg class="w-4 h-4 editor-icon" viewBox="0 0 24 24" fill="currentColor"><rect x="2" y="2" width="20" height="20" rx="6"/></svg></button>
                    <button type="button" aria-label="{{ __('Square') }}" @click="bioPage.avatar_shape = 'square'" :class="bioPage.avatar_shape === 'square' ? 'ring-2 ring-blue-500 active' : ''" class="option-btn w-9 h-9 rounded-lg flex items-center justify-center" title="{{ __('Square') }}"><svg class="w-4 h-4 editor-icon" viewBox="0 0 24 24" fill="currentColor"><rect x="2" y="2" width="20" height="20"/></svg></button>
                    <span class="text-xs editor-text-muted ml-1">{{ __('Not used by Hero and Cutout.') }}</span>
                </div>
            </div>
        </div>
    </section>
    <section class="be-sec" id="design-theme" role="tabpanel" :aria-labelledby="'design-tab-theme'" x-show="current === 'theme'" x-cloak>
        <div class="be-sec-head">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01"/></svg>
            <span class="be-sec-title">{{ __('Theme') }}</span>
            <span class="be-sec-hint" x-text="themes[bioPage.theme]?.name || $tr('Default')"></span>
        </div>
        <div class="be-sec-body" id="design-theme-body">
            <p class="text-xs editor-text-muted mb-3">{{ __('A theme sets the wallpaper, text and button colors at once. Pick Default to set everything yourself, or use the copy icon on a theme to start from it.') }}</p>
        <div class="grid gap-2" style="grid-template-columns:repeat(auto-fit,minmax(70px,1fr))">
            <template x-for="(theme, id) in themes" :key="id">
                <div class="relative group">
                    <button @click="bioPage.theme = id; applyTheme(id)" 
                            :class="bioPage.theme === id ? 'ring-2 ring-blue-500' : ''"
                            class="w-full p-1.5 rounded-lg border border-slate-200 dark:border-(--editor-border) hover:border-blue-500 transition-all">
                        <div class="w-full aspect-3/4 rounded-lg overflow-hidden" 
                             :style="{ background: theme.background }">
                            <div class="h-full flex flex-col items-center justify-center p-2">
                                <div class="w-5 h-5 rounded-full bg-white/30 mb-1"></div>
                                <div class="w-8 h-1 rounded-sm" :style="{ backgroundColor: theme.text }"></div>
                                <div class="w-full mt-2 space-y-1">
                                    <div class="w-full h-2 rounded-sm" :style="{ backgroundColor: theme.link_bg }"></div>
                                    <div class="w-full h-2 rounded-sm" :style="{ backgroundColor: theme.link_bg }"></div>
                                </div>
                            </div>
                        </div>
                        <p class="text-xs font-medium text-slate-600 dark:text-slate-300 text-center mt-1 truncate" x-text="theme.name"></p>
                    </button>
                    <!-- Copy Style Dropdown (only for non-default themes) -->
                    <template x-if="id !== 'default'">
                        <div x-data="{ showCopyMenu: false }" class="absolute top-1 right-1 z-10">
                            <button :aria-label="$tr('Copy the style of :theme to the Default theme', { theme: theme.name })" @click.stop="showCopyMenu = !showCopyMenu" 
                                    class="w-6 h-6 rounded-full bg-black/60 backdrop-blur-xs flex items-center justify-center text-white hover:bg-black/80 transition-colors"
                                    title="{{ __('Copy to the Default theme') }}">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                                </svg>
                            </button>
                            <div x-show="showCopyMenu" @click.away="showCopyMenu = false" 
                                 x-transition
                                 class="absolute right-0 mt-1 w-36 rounded-lg shadow-xl py-1 text-sm z-50"
                                 style="background: var(--editor-panel-bg); border: 1px solid var(--editor-border);">
                                <button @click.stop="copyThemeStyle(id, 'button'); showCopyMenu = false" 
                                        class="w-full px-3 py-1.5 text-left hover:bg-slate-100 dark:hover:bg-slate-700 flex items-center gap-2">
                                    <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 15l-2 5L9 9l11 4-5 2zm0 0l5 5M7.188 2.239l.777 2.897M5.136 7.965l-2.898-.777M13.95 4.05l-2.122 2.122m-5.657 5.656l-2.12 2.122"/>
                                    </svg>
                                    {{ __('Button style') }}
                                </button>
                                <button @click.stop="copyThemeStyle(id, 'background'); showCopyMenu = false" 
                                        class="w-full px-3 py-1.5 text-left hover:bg-slate-100 dark:hover:bg-slate-700 flex items-center gap-2">
                                    <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                    </svg>
                                    {{ __('Background') }}
                                </button>
                                <button @click.stop="copyThemeStyle(id, 'all'); showCopyMenu = false" 
                                        class="w-full px-3 py-1.5 text-left hover:bg-slate-100 dark:hover:bg-slate-700 flex items-center gap-2">
                                    <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                                    </svg>
                                    {{ __('Copy everything') }}
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </template>
        </div>
        </div>
    </section>
    <section class="be-sec" id="design-wallpaper" role="tabpanel" :aria-labelledby="'design-tab-wallpaper'" x-show="current === 'wallpaper'" x-cloak>
        <div class="be-sec-head">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            <span class="be-sec-title">{{ __('Wallpaper') }}</span>
            <span class="be-sec-hint" x-text="bioPage.theme !== 'default' ? $tr('From theme') : ({solid:$tr('Color'),gradient:$tr('Gradient'),image:$tr('Picture')})[bioPage.background_type] || $tr('Color')"></span>
        </div>
        <div class="be-sec-body" id="design-wallpaper-body">
            <div x-show="bioPage.theme === 'default'">
                <div class="space-y-3">
                    <!-- Background Type Tabs -->
                    <div class="flex gap-1 bg-slate-100 dark:bg-slate-700 rounded-lg p-1">
                        <button @click="bioPage.background_type = 'solid'; if(!bioPage.background_value || bioPage.background_value.includes('gradient') || bioPage.background_value.includes('/')) bioPage.background_value = '#ffffff';" 
                                :class="bioPage.background_type === 'solid' ? 'bg-white dark:bg-slate-600 shadow-xs' : ''"
                                class="flex-1 py-1.5 px-3 rounded-md text-xs font-medium transition-all">{{ __('Color') }}</button>
                        <button @click="bioPage.background_type = 'gradient'; if(!bioPage.background_value || !bioPage.background_value.includes('gradient')) bioPage.background_value = 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)';" 
                                :class="bioPage.background_type === 'gradient' ? 'bg-white dark:bg-slate-600 shadow-xs' : ''"
                                class="flex-1 py-1.5 px-3 rounded-md text-xs font-medium transition-all">{{ __('Gradient') }}</button>
                        <button @click="bioPage.background_type = 'image'" 
                                :class="bioPage.background_type === 'image' ? 'bg-white dark:bg-slate-600 shadow-xs' : ''"
                                class="flex-1 py-1.5 px-3 rounded-md text-xs font-medium transition-all">{{ __('Image') }}</button>
                    </div>
                    <!-- Solid Color -->
                    <div x-show="bioPage.background_type === 'solid'" class="flex items-center gap-2">
                        <input aria-label="{{ __('Background color') }}" type="color" x-model="bioPage.background_value" class="color-picker-input w-10 h-10">
                        <input aria-label="{{ __('Background color') }}" type="text" x-model="bioPage.background_value" class="form-input flex-1 text-sm py-2" placeholder="#ffffff" autocomplete="off" data-lpignore="true" data-1p-ignore="true">
                    </div>
                    <!-- Gradient -->
                    <div x-show="bioPage.background_type === 'gradient'" class="grid grid-cols-4 gap-2">
                        <button aria-label="{{ __('Purple') }}" @click="bioPage.background_value = 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)'" class="h-10 rounded-lg" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%)"></button>
                        <button aria-label="{{ __('Pink') }}" @click="bioPage.background_value = 'linear-gradient(135deg, #f093fb 0%, #f5576c 100%)'" class="h-10 rounded-lg" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%)"></button>
                        <button aria-label="{{ __('Blue') }}" @click="bioPage.background_value = 'linear-gradient(135deg, #4facfe 0%, #00f2fe 100%)'" class="h-10 rounded-lg" style="background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%)"></button>
                        <button aria-label="{{ __('Dark blue') }}" @click="bioPage.background_value = 'linear-gradient(135deg, #0f172a 0%, #1e293b 100%)'" class="h-10 rounded-lg" style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%)"></button>
                        <button aria-label="{{ __('Rose') }}" @click="bioPage.background_value = 'linear-gradient(135deg, #ff9a9e 0%, #fecfef 100%)'" class="h-10 rounded-lg" style="background: linear-gradient(135deg, #ff9a9e 0%, #fecfef 100%)"></button>
                        <button aria-label="{{ __('Mint') }}" @click="bioPage.background_value = 'linear-gradient(135deg, #a8edea 0%, #fed6e3 100%)'" class="h-10 rounded-lg" style="background: linear-gradient(135deg, #a8edea 0%, #fed6e3 100%)"></button>
                        <button aria-label="{{ __('Peach') }}" @click="bioPage.background_value = 'linear-gradient(135deg, #ffecd2 0%, #fcb69f 100%)'" class="h-10 rounded-lg" style="background: linear-gradient(135deg, #ffecd2 0%, #fcb69f 100%)"></button>
                        <button aria-label="{{ __('Black') }}" @click="bioPage.background_value = 'linear-gradient(135deg, #000000 0%, #434343 100%)'" class="h-10 rounded-lg" style="background: linear-gradient(135deg, #000000 0%, #434343 100%)"></button>
                    </div>
                    <!-- Image -->
                    <div x-show="bioPage.background_type === 'image'">
                        <input aria-label="{{ __('Upload picture') }}" type="file" accept="image/png,image/jpeg,image/gif,image/webp,image/bmp" class="hidden" x-ref="bgImageInput" @change="uploadBackgroundImage($event)">
                        <div class="flex items-center gap-2">
                            <button type="button" @click="$refs.bgImageInput.click()" class="btn btn-secondary flex-1 text-sm py-2">{{ __('Upload picture') }}</button>
                            @if (\Hop\Bio\Support\PixelHopMedia::enabled())
                            <button type="button" x-show="pixelhopAvailable()" @click="openPixelHop('background')" class="btn btn-secondary flex-1 text-sm py-2">{{ __('Choose from PixelHop') }}</button>
                            @endif
                        </div>
                        <template x-if="bioPage.background_value && bioPage.background_type === 'image' && bioPage.background_value.length > 0">
                            <div class="mt-2 relative rounded-lg overflow-hidden">
                                <img :src="bioPage.background_value" 
                                     class="w-full h-16 object-cover" 
                                     alt="{{ __('Background') }}"
                                     x-on:error="$el.style.display='none'; $el.parentElement.querySelector('.bg-error')?.classList.remove('hidden')"
                                     x-on:load="$el.style.display='block'; $el.parentElement.querySelector('.bg-error')?.classList.add('hidden')">
                                <div class="bg-error hidden absolute inset-0 flex items-center justify-center bg-slate-100 dark:bg-slate-800 text-xs text-slate-500">
                                    <span>{{ __('Picture not found') }}</span>
                                </div>
                                <button aria-label="{{ __('Remove picture') }}" @click="bioPage.background_value = ''; bioPage.background_image = ''" class="absolute top-1 right-1 p-1 bg-red-500 text-white rounded-full hover:bg-red-600">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                </button>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
            <div x-show="bioPage.theme !== 'default'" class="flex items-start gap-2 text-xs text-slate-500 dark:text-slate-400 p-2 rounded-lg bg-slate-100 dark:bg-slate-800">
                <svg class="w-4 h-4 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>{!! __('The wallpaper comes from the theme :theme.', ['theme' => '<strong x-text="themes[bioPage.theme]?.name || bioPage.theme"></strong>']) !!} <button type="button" class="underline" @click="copyThemeStyle(bioPage.theme, 'all')">{{ __('Copy it to Default to change it') }}</button></span>
            </div>
            <div class="mt-4">
                <label class="form-label text-xs mb-2">{{ __('Animation') }}</label>
                <div class="grid grid-cols-4 gap-2">
                    <button @click="bioPage.background_animation = 'none'" 
                            :class="(bioPage.background_animation === 'none' || !bioPage.background_animation) ? 'ring-2 ring-blue-500 border-blue-500' : 'border-slate-200 dark:border-(--editor-border)'" 
                            class="p-3 rounded-lg border flex flex-col items-center gap-1.5 transition-all">
                        <div class="w-8 h-8 flex items-center justify-center text-slate-400">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                        </div>
                        <span class="text-xs font-medium">{{ __('None') }}</span>
                    </button>
                    <button @click="bioPage.background_animation = 'snow'" 
                            :class="bioPage.background_animation === 'snow' ? 'ring-2 ring-blue-500 border-blue-500' : 'border-slate-200 dark:border-(--editor-border)'" 
                            class="p-3 rounded-lg border flex flex-col items-center gap-1.5 transition-all">
                        <div class="w-8 h-8 flex items-center justify-center text-xl">❄️</div>
                        <span class="text-xs font-medium">{{ __('Snow') }}</span>
                    </button>
                    <button @click="bioPage.background_animation = 'leaves'" 
                            :class="bioPage.background_animation === 'leaves' ? 'ring-2 ring-blue-500 border-blue-500' : 'border-slate-200 dark:border-(--editor-border)'" 
                            class="p-3 rounded-lg border flex flex-col items-center gap-1.5 transition-all">
                        <div class="w-8 h-8 flex items-center justify-center text-xl">🍂</div>
                        <span class="text-xs font-medium">{{ __('Leaves') }}</span>
                    </button>
                    <button @click="bioPage.background_animation = 'rain'" 
                            :class="bioPage.background_animation === 'rain' ? 'ring-2 ring-blue-500 border-blue-500' : 'border-slate-200 dark:border-(--editor-border)'" 
                            class="p-3 rounded-lg border flex flex-col items-center gap-1.5 transition-all">
                        <div class="w-8 h-8 flex items-center justify-center text-xl">🌧️</div>
                        <span class="text-xs font-medium">{{ __('Rain') }}</span>
                    </button>
                    <button @click="bioPage.background_animation = 'stars'" 
                            :class="bioPage.background_animation === 'stars' ? 'ring-2 ring-blue-500 border-blue-500' : 'border-slate-200 dark:border-(--editor-border)'" 
                            class="p-3 rounded-lg border flex flex-col items-center gap-1.5 transition-all">
                        <div class="w-8 h-8 flex items-center justify-center text-xl">✨</div>
                        <span class="text-xs font-medium">{{ __('Stars') }}</span>
                    </button>
                    <button @click="bioPage.background_animation = 'hearts'" 
                            :class="bioPage.background_animation === 'hearts' ? 'ring-2 ring-blue-500 border-blue-500' : 'border-slate-200 dark:border-(--editor-border)'" 
                            class="p-3 rounded-lg border flex flex-col items-center gap-1.5 transition-all">
                        <div class="w-8 h-8 flex items-center justify-center text-xl">💕</div>
                        <span class="text-xs font-medium">{{ __('Hearts') }}</span>
                    </button>
                    <button @click="bioPage.background_animation = 'confetti'" 
                            :class="bioPage.background_animation === 'confetti' ? 'ring-2 ring-blue-500 border-blue-500' : 'border-slate-200 dark:border-(--editor-border)'" 
                            class="p-3 rounded-lg border flex flex-col items-center gap-1.5 transition-all">
                        <div class="w-8 h-8 flex items-center justify-center text-xl">🎊</div>
                        <span class="text-xs font-medium">{{ __('Confetti') }}</span>
                    </button>
                    <button @click="bioPage.background_animation = 'particles'" 
                            :class="bioPage.background_animation === 'particles' ? 'ring-2 ring-blue-500 border-blue-500' : 'border-slate-200 dark:border-(--editor-border)'" 
                            class="p-3 rounded-lg border flex flex-col items-center gap-1.5 transition-all">
                        <div class="w-8 h-8 flex items-center justify-center text-xl">🔮</div>
                        <span class="text-xs font-medium">{{ __('Particles') }}</span>
                    </button>
                    <button @click="bioPage.background_animation = 'matrix'" 
                            :class="bioPage.background_animation === 'matrix' ? 'ring-2 ring-blue-500 border-blue-500' : 'border-slate-200 dark:border-(--editor-border)'" 
                            class="p-3 rounded-lg border flex flex-col items-center gap-1.5 transition-all"
                            x-show="bioPage.theme === 'neon' || bioPage.theme === 'matrix'">
                        <div class="w-8 h-8 flex items-center justify-center text-green-500 font-mono font-bold text-lg">01</div>
                        <span class="text-xs font-medium">{{ __('Matrix') }}</span>
                    </button>
                </div>
            </div>
        </div>
    </section>
    <section class="be-sec" id="design-text" role="tabpanel" :aria-labelledby="'design-tab-text'" x-show="current === 'text'" x-cloak>
        <div class="be-sec-head">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h8m-8 6h16"/></svg>
            <span class="be-sec-title">{{ __('Text') }}</span>
            <span class="be-sec-hint" x-text="getFontDisplayName(bioPage.font_family || 'inter')"></span>
        </div>
        <div class="be-sec-body" id="design-text-body">
                <div class="space-y-3">
                    <div class="relative" x-data="{ showFontPicker: false }">
                        <label class="form-label text-xs mb-1">{{ __('Font family') }}</label>
                        <button @click="showFontPicker = !showFontPicker" type="button" class="w-full form-input text-sm py-2 text-left flex items-center justify-between">
                            <span :style="{ fontFamily: getFontFamily(bioPage.font_family || 'inter') }" x-text="getFontDisplayName(bioPage.font_family || 'inter')"></span>
                            <svg class="w-4 h-4 editor-text-muted" :class="{ 'rotate-180': showFontPicker }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="showFontPicker" x-transition @click.away="showFontPicker = false" class="absolute z-50 mt-1 w-full rounded-lg shadow-xl max-h-48 overflow-y-auto" style="background: var(--editor-panel-bg);">
                            <template x-for="font in ['inter', 'poppins', 'roboto', 'montserrat', 'nunito', 'open-sans', 'dm-sans', 'manrope', 'space-grotesk', 'oswald', 'playfair-display']">
                                <button @click="bioPage.font_family = font; showFontPicker = false" :class="bioPage.font_family === font ? 'bg-blue-600 text-white' : 'hover:bg-slate-100 dark:hover:bg-slate-700'" class="w-full px-3 py-2 text-left text-sm transition-colors" :style="{ fontFamily: getFontFamily(font) }">
                                    <span x-text="getFontDisplayName(font)"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="bfappear-1" class="form-label text-xs mb-1">{{ __('Title color') }}</label>
                            <div class="flex items-center gap-2">
                                <input id="bfappear-1" type="color" :value="bioPage.title_color || '#1e293b'" @input="bioPage.title_color = $event.target.value" class="color-picker-input w-8 h-8">
                                <input aria-label="{{ __('Title color') }}" type="text" x-model="bioPage.title_color" class="form-input flex-1 text-xs py-1.5" placeholder="#1e293b" autocomplete="off" data-lpignore="true" data-1p-ignore="true">
                            </div>
                        </div>
                        <div>
                            <label for="bfappear-2" class="form-label text-xs mb-1">{{ __('Bio color') }}</label>
                            <div class="flex items-center gap-2">
                                <input id="bfappear-2" type="color" :value="bioPage.bio_color || '#64748b'" @input="bioPage.bio_color = $event.target.value" class="color-picker-input w-8 h-8">
                                <input aria-label="{{ __('Bio color') }}" type="text" x-model="bioPage.bio_color" class="form-input flex-1 text-xs py-1.5" placeholder="#64748b" autocomplete="off" data-lpignore="true" data-1p-ignore="true">
                            </div>
                        </div>
                    </div>
                </div>
        </div>
    </section>
    <section class="be-sec" id="design-buttons" role="tabpanel" :aria-labelledby="'design-tab-buttons'" x-show="current === 'buttons'" x-cloak>
        <div class="be-sec-head">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 15l-2 5L9 9l11 4-5 2zm0 0l5 5M7.188 2.239l.777 2.897M5.136 7.965l-2.898-.777M13.95 4.05l-2.122 2.122m-5.657 5.656l-2.12 2.122"/></svg>
            <span class="be-sec-title">{{ __('Buttons') }}</span>
            <span class="be-sec-hint" x-text="({'rounded-sm':$tr('Rounded'),rounded:$tr('Rounded'),pill:$tr('Pill'),square:$tr('Square')})[bioPage.block_shape] || $tr('Rounded')"></span>
        </div>
        <div class="be-sec-body" id="design-buttons-body">
                <div class="space-y-3">
                    <!-- Shape -->
                    <div>
                        <label class="form-label text-xs mb-2">{{ __('Button shape') }}</label>
                        <div class="grid grid-cols-3 gap-2">
                            <button @click="bioPage.block_shape = 'rounded-sm'" :class="['rounded-sm', 'rounded'].includes(bioPage.block_shape) || !bioPage.block_shape ? 'ring-2 ring-blue-500 border-blue-500' : 'border-slate-200 dark:border-(--editor-border)'" class="p-2 rounded-lg border flex flex-col items-center gap-1">
                                <div class="w-full h-4 bg-slate-300 dark:bg-slate-600 rounded-lg"></div>
                                <span class="text-[10px] font-medium">{{ __('Rounded') }}</span>
                            </button>
                            <button @click="bioPage.block_shape = 'pill'" :class="bioPage.block_shape === 'pill' ? 'ring-2 ring-blue-500 border-blue-500' : 'border-slate-200 dark:border-(--editor-border)'" class="p-2 rounded-lg border flex flex-col items-center gap-1">
                                <div class="w-full h-4 bg-slate-300 dark:bg-slate-600 rounded-full"></div>
                                <span class="text-[10px] font-medium">{{ __('Pill') }}</span>
                            </button>
                            <button @click="bioPage.block_shape = 'square'" :class="bioPage.block_shape === 'square' ? 'ring-2 ring-blue-500 border-blue-500' : 'border-slate-200 dark:border-(--editor-border)'" class="p-2 rounded-lg border flex flex-col items-center gap-1">
                                <div class="w-full h-4 bg-slate-300 dark:bg-slate-600 rounded-xs"></div>
                                <span class="text-[10px] font-medium">{{ __('Square') }}</span>
                            </button>
                        </div>
                    </div>
                    <!-- Shadow -->
                    <div>
                        <label class="form-label text-xs mb-2">{{ __('Button shadow') }}</label>
                        <div class="grid grid-cols-5 gap-1">
                            <button @click="bioPage.block_shadow = 'none'" :class="bioPage.block_shadow === 'none' ? 'ring-2 ring-blue-500' : ''" class="p-2 rounded-lg border border-slate-200 dark:border-(--editor-border) text-center">
                                <div class="w-full h-3 bg-slate-300 dark:bg-slate-600 rounded-sm mx-auto"></div>
                                <span class="text-[9px] font-medium block mt-1">{{ __('None') }}</span>
                            </button>
                            <button @click="bioPage.block_shadow = 'sm'" :class="bioPage.block_shadow === 'sm' ? 'ring-2 ring-blue-500' : ''" class="p-2 rounded-lg border border-slate-200 dark:border-(--editor-border) text-center">
                                <div class="w-full h-3 bg-slate-300 dark:bg-slate-600 rounded-sm shadow-xs mx-auto"></div>
                                <span class="text-[9px] font-medium block mt-1">S</span>
                            </button>
                            <button @click="bioPage.block_shadow = 'md'" :class="bioPage.block_shadow === 'md' ? 'ring-2 ring-blue-500' : ''" class="p-2 rounded-lg border border-slate-200 dark:border-(--editor-border) text-center">
                                <div class="w-full h-3 bg-slate-300 dark:bg-slate-600 rounded-sm shadow-md mx-auto"></div>
                                <span class="text-[9px] font-medium block mt-1">M</span>
                            </button>
                            <button @click="bioPage.block_shadow = 'lg'" :class="bioPage.block_shadow === 'lg' ? 'ring-2 ring-blue-500' : ''" class="p-2 rounded-lg border border-slate-200 dark:border-(--editor-border) text-center">
                                <div class="w-full h-3 bg-slate-300 dark:bg-slate-600 rounded-sm shadow-lg mx-auto"></div>
                                <span class="text-[9px] font-medium block mt-1">L</span>
                            </button>
                            <button @click="bioPage.block_shadow = 'xl'" :class="bioPage.block_shadow === 'xl' ? 'ring-2 ring-blue-500' : ''" class="p-2 rounded-lg border border-slate-200 dark:border-(--editor-border) text-center">
                                <div class="w-full h-3 bg-slate-300 dark:bg-slate-600 rounded-sm shadow-xl mx-auto"></div>
                                <span class="text-[9px] font-medium block mt-1">XL</span>
                            </button>
                        </div>
                    </div>
                    <!-- Colours -->
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="bfappear-3" class="form-label text-xs mb-1">{{ __('Button fill') }}</label>
                            <div class="flex items-center gap-2">
                                <input id="bfappear-3" type="color" :value="bioPage.link_bg_color || '#f1f5f9'" @input="setButtonColor('bg', $event.target.value)" class="color-picker-input w-8 h-8">
                                <input aria-label="{{ __('Button fill') }}" type="text" :value="bioPage.link_bg_color" @input="setButtonColor('bg', $event.target.value)" class="form-input flex-1 text-xs py-1.5" placeholder="#f1f5f9" autocomplete="off" data-lpignore="true" data-1p-ignore="true">
                            </div>
                        </div>
                        <div>
                            <label for="bfappear-4" class="form-label text-xs mb-1">{{ __('Button text') }}</label>
                            <div class="flex items-center gap-2">
                                <input id="bfappear-4" type="color" :value="bioPage.link_text_color || '#1e293b'" @input="setButtonColor('text', $event.target.value)" class="color-picker-input w-8 h-8">
                                <input aria-label="{{ __('Button text color') }}" type="text" :value="bioPage.link_text_color" @input="setButtonColor('text', $event.target.value)" class="form-input flex-1 text-xs py-1.5" placeholder="#1e293b" autocomplete="off" data-lpignore="true" data-1p-ignore="true">
                            </div>
                        </div>
                    </div>
                    <p class="text-xs editor-text-muted -mt-1" x-show="bioPage.theme !== 'default'">{{ __('A theme sets these; changing them switches the page to the Default theme with your colors.') }}</p>
                    <!-- Hover Effect -->
                    <div>
                        <label class="form-label text-xs mb-2">{{ __('Hover effect') }}</label>
                        <style>
                            @keyframes hover-preview-scale { 0%, 100% { transform: scale(1); } 50% { transform: scale(1.15); } }
                            @keyframes hover-preview-glow { 0%, 100% { box-shadow: 0 0 0 rgba(59, 130, 246, 0); } 50% { box-shadow: 0 0 12px rgba(59, 130, 246, 0.6); } }
                            @keyframes hover-preview-lift { 0%, 100% { transform: translateY(0); box-shadow: 0 1px 2px rgba(0,0,0,0.1); } 50% { transform: translateY(-4px); box-shadow: 0 6px 12px rgba(0,0,0,0.15); } }
                            @keyframes hover-preview-glossy { 0%, 100% { background-position: 100% 0; } 50% { background-position: 0% 0; } }
                            @keyframes hover-preview-color { 0%, 100% { background-color: rgb(148 163 184); } 50% { background-color: rgb(96 165 250); } }
                            /* Animations only run on hover OR when selected */
                            .hover-btn:hover .hover-preview-item.scale-item, .hover-btn.selected .hover-preview-item.scale-item { animation: hover-preview-scale 1.5s ease-in-out infinite; }
                            .hover-btn:hover .hover-preview-item.glow-item, .hover-btn.selected .hover-preview-item.glow-item { animation: hover-preview-glow 1.5s ease-in-out infinite; }
                            .hover-btn:hover .hover-preview-item.lift-item, .hover-btn.selected .hover-preview-item.lift-item { animation: hover-preview-lift 1.5s ease-in-out infinite; }
                            .hover-btn:hover .hover-preview-item.glossy-item, .hover-btn.selected .hover-preview-item.glossy-item { 
                                background: linear-gradient(90deg, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0.5) 50%, rgba(255,255,255,0.1) 100%), linear-gradient(to bottom, #94a3b8, #64748b) !important;
                                background-size: 200% 100%, 100% 100% !important;
                                animation: hover-preview-glossy 2s ease-in-out infinite;
                            }
                            .hover-btn:hover .hover-preview-item.color-item, .hover-btn.selected .hover-preview-item.color-item { animation: hover-preview-color 1.5s ease-in-out infinite; }
                            .hover-preview-item.glossy-item { 
                                background: linear-gradient(to bottom, #94a3b8, #64748b);
                            }
                        </style>
                        <div class="grid grid-cols-3 gap-2">
                            <button @click="bioPage.hover_effect = 'none'" 
                                    :class="(bioPage.hover_effect === 'none' || !bioPage.hover_effect) ? 'ring-2 ring-blue-500 border-blue-500 selected' : 'border-slate-200 dark:border-(--editor-border)'" 
                                    class="hover-btn p-2 rounded-lg border flex flex-col items-center gap-1 transition-all">
                                <div class="w-full h-4 bg-slate-300 dark:bg-slate-600 rounded-lg"></div>
                                <span class="text-[9px] font-medium">{{ __('None') }}</span>
                            </button>
                            <button @click="bioPage.hover_effect = 'scale'" 
                                    :class="bioPage.hover_effect === 'scale' ? 'ring-2 ring-blue-500 border-blue-500 selected' : 'border-slate-200 dark:border-(--editor-border)'" 
                                    class="hover-btn p-2 rounded-lg border flex flex-col items-center gap-1 transition-all">
                                <div class="hover-preview-item scale-item w-full h-4 bg-slate-400 dark:bg-slate-500 rounded-lg"></div>
                                <span class="text-[9px] font-medium">{{ __('Scale') }}</span>
                            </button>
                            <button @click="bioPage.hover_effect = 'glow'" 
                                    :class="bioPage.hover_effect === 'glow' ? 'ring-2 ring-blue-500 border-blue-500 selected' : 'border-slate-200 dark:border-(--editor-border)'" 
                                    class="hover-btn p-2 rounded-lg border flex flex-col items-center gap-1 transition-all">
                                <div class="hover-preview-item glow-item w-full h-4 bg-slate-400 dark:bg-slate-500 rounded-lg"></div>
                                <span class="text-[9px] font-medium">{{ __('Glow') }}</span>
                            </button>
                            <button @click="bioPage.hover_effect = 'lift'" 
                                    :class="bioPage.hover_effect === 'lift' ? 'ring-2 ring-blue-500 border-blue-500 selected' : 'border-slate-200 dark:border-(--editor-border)'" 
                                    class="hover-btn p-2 rounded-lg border flex flex-col items-center gap-1 transition-all">
                                <div class="hover-preview-item lift-item w-full h-4 bg-slate-400 dark:bg-slate-500 rounded-lg"></div>
                                <span class="text-[9px] font-medium">{{ __('Lift') }}</span>
                            </button>
                            <button @click="bioPage.hover_effect = 'glossy'" 
                                    :class="bioPage.hover_effect === 'glossy' ? 'ring-2 ring-blue-500 border-blue-500 selected' : 'border-slate-200 dark:border-(--editor-border)'" 
                                    class="hover-btn p-2 rounded-lg border flex flex-col items-center gap-1 transition-all">
                                <div class="hover-preview-item glossy-item w-full h-4 rounded-lg bg-slate-400 dark:bg-slate-500"></div>
                                <span class="text-[9px] font-medium">{{ __('Glossy') }}</span>
                            </button>
                            <button @click="bioPage.hover_effect = 'color-shift'" 
                                    :class="bioPage.hover_effect === 'color-shift' ? 'ring-2 ring-blue-500 border-blue-500 selected' : 'border-slate-200 dark:border-(--editor-border)'" 
                                    class="hover-btn p-2 rounded-lg border flex flex-col items-center gap-1 transition-all">
                                <div class="hover-preview-item color-item w-full h-4 rounded-lg bg-slate-400 dark:bg-slate-500"></div>
                                <span class="text-[9px] font-medium">{{ __('Color shift') }}</span>
                            </button>
                        </div>
                    </div>
                </div>
        </div>
    </section>
</div>
