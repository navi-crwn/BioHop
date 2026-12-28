<!-- Profile Tab Content -->
<div class="space-y-4">
    <!-- Profile & QR Code Row -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <!-- Profile Card -->
        <div class="editor-card">
            <div class="editor-card-header">
                <h3 class="editor-card-title">{{ __('Profile') }}</h3>
            </div>
        <div class="p-4">
            <!-- Avatar Row with responsive layout -->
            <div class="flex flex-col sm:flex-row gap-4 mb-4">
                <!-- Avatar with shape selector below -->
                <div class="flex flex-col items-center gap-3 shrink-0">
                    <div class="relative">
                        <div class="w-24 h-24 rounded-full bg-slate-200 dark:bg-slate-700 overflow-hidden"
                             :class="{ 'rounded-xl': ['rounded', 'rounded-sm'].includes(bioPage.avatar_shape), 'rounded-none': bioPage.avatar_shape === 'square' }">
                            <template x-if="bioPage.avatar_url">
                                <img :src="bioPage.avatar_url.startsWith('/storage/') || bioPage.avatar_url.startsWith('http') ? bioPage.avatar_url : '/storage/' + bioPage.avatar_url" alt="{{ __('Profile picture') }}" class="w-full h-full object-cover">
                            </template>
                            <template x-if="!bioPage.avatar_url">
                                <div class="w-full h-full flex items-center justify-center bg-linear-to-br from-blue-500 to-indigo-600 text-white text-2xl font-bold" x-text="(bioPage.title || 'U').charAt(0).toUpperCase()"></div>
                            </template>
                        </div>
                        <!-- Camera button overlay -->
                        <input aria-label="{{ __('Upload profile picture') }}" type="file" accept="image/png,image/jpeg,image/gif,image/webp,image/bmp" class="hidden" x-ref="avatarInput" @change="uploadAvatar($event)">
                        <button type="button" data-hit aria-label="{{ __('Change profile picture') }}" @click="$refs.avatarInput.click()" 
                                class="absolute bottom-0 left-1/2 -translate-x-1/2 translate-y-1/3 w-8 h-8 bg-blue-600 hover:bg-blue-700 rounded-lg flex items-center justify-center shadow-lg border-2 border-slate-900 transition-colors z-10" style="aspect-ratio: 1/1;">
                            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                        </button>
                    </div>
                    @if (\Hop\Bio\Support\PixelHopMedia::enabled())
                    <button type="button" class="btn btn-secondary text-xs py-1.5 px-3" x-show="pixelhopAvailable()" @click="openPixelHop('avatar')">{{ __('Choose from PixelHop') }}</button>
                    @endif
                    <button type="button" class="btn btn-secondary text-xs py-1.5 px-3" x-show="bioPage.avatar_url" x-cloak @click="bioPage.avatar_url = null" aria-label="{{ __('Remove the profile picture') }}">{{ __('Remove') }}</button>
                    <!-- Avatar Shape buttons - horizontal below avatar -->
                    <p class="text-xs editor-text-muted text-center mt-1" x-show="['hero', 'cutout'].includes(bioPage.header_layout)" x-cloak>{{ __('The shape is not used by this header style.') }}</p>
                    <div class="flex flex-col items-center gap-1 mt-1" x-show="!['hero', 'cutout'].includes(bioPage.header_layout)">
                        <span class="text-xs editor-text-muted">{{ __('Shape') }}</span>
                        <div class="flex items-center gap-2">
                            <button aria-label="{{ __('Circle') }}" @click="bioPage.avatar_shape = 'circle'" 
                                :class="bioPage.avatar_shape === 'circle' || !bioPage.avatar_shape ? 'ring-2 ring-blue-500 active' : ''"
                                class="option-btn w-8 h-8 rounded-lg transition-all flex items-center justify-center" title="{{ __('Circle') }}">
                                <svg class="w-4 h-4 editor-icon" viewBox="0 0 24 24" fill="currentColor">
                                    <circle cx="12" cy="12" r="10"/>
                                </svg>
                            </button>
                            <button aria-label="{{ __('Rounded') }}" @click="bioPage.avatar_shape = 'rounded'" 
                                    :class="['rounded', 'rounded-sm'].includes(bioPage.avatar_shape) ? 'ring-2 ring-blue-500 active' : ''"
                                    class="option-btn w-8 h-8 rounded-lg transition-all flex items-center justify-center" title="{{ __('Rounded') }}">
                                <svg class="w-4 h-4 editor-icon" viewBox="0 0 24 24" fill="currentColor">
                                    <rect x="2" y="2" width="20" height="20" rx="6"/>
                                </svg>
                            </button>
                            <button aria-label="{{ __('Square') }}" @click="bioPage.avatar_shape = 'square'" 
                                    :class="bioPage.avatar_shape === 'square' ? 'ring-2 ring-blue-500 active' : ''"
                                    class="option-btn w-8 h-8 rounded-lg transition-all flex items-center justify-center" title="{{ __('Square') }}">
                                <svg class="w-4 h-4 editor-icon" viewBox="0 0 24 24" fill="currentColor">
                                    <rect x="2" y="2" width="20" height="20"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>
                <!-- Form fields -->
                <div class="flex-1 min-w-0 space-y-3">
                    <div class="form-group mb-0">
                        <label for="bfprofil-1" class="form-label">{{ __('Display name') }} <span class="text-xs editor-text-muted" x-text="'(' + (bioPage.title?.length || 0) + '/{{ \Hop\Bio\Models\BioPage::TITLE_MAX }})'"></span></label>
                        <input id="bfprofil-1" type="text" x-model="bioPage.title" @input="bioPage.title = $event.target.value.slice(0, {{ \Hop\Bio\Models\BioPage::TITLE_MAX }})" class="form-input" placeholder="{{ __('Your name') }}" maxlength="{{ \Hop\Bio\Models\BioPage::TITLE_MAX }}" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-form-type="other">
                    </div>
                    <div class="form-group mb-0">
                        <label for="bfprofil-2" class="form-label">{{ __('Bio') }} <span class="text-xs editor-text-muted" x-text="'(' + (bioPage.bio?.length || 0) + '/{{ \Hop\Bio\Models\BioPage::BIO_MAX }})'"></span></label>
                        <textarea id="bfprofil-2" x-model="bioPage.bio" @input="bioPage.bio = $event.target.value.slice(0, {{ \Hop\Bio\Models\BioPage::BIO_MAX }})" class="form-input form-textarea" placeholder="{{ __('Tell visitors about yourself') }}" rows="2" maxlength="{{ \Hop\Bio\Models\BioPage::BIO_MAX }}"></textarea>
                    </div>
                    <!-- Status chip -->
                    <div class="form-group">
                        <label for="bfprofil-st" class="form-label">{{ __('Status') }} <span class="text-xs editor-text-muted">{{ __('(optional)') }}</span></label>
                        <input id="bfprofil-st" type="text" maxlength="60" x-model="bioPage.status_text" class="form-input" placeholder="{{ __('Open for commissions') }}" autocomplete="off">
                        <div class="mt-2 grid grid-cols-2 gap-3" x-show="bioPage.status_text">
                            <div>
                                <label for="bfprofil-su" class="form-label text-xs mb-1">{{ __('Hide it on') }}</label>
                                <input id="bfprofil-su" type="datetime-local" :value="toLocalInput(bioPage.status_until)" @input="bioPage.status_until = fromLocalInput($event.target.value) || null" class="form-input text-xs">
                            </div>
                            <p class="text-xs editor-text-muted self-end">{{ __('A small green chip under your name. Leave the date empty to keep it until you remove it.') }}</p>
                        </div>
                    </div>
                    <!-- Badge Feature -->
                    <div class="form-group mb-0">
                        <label class="form-label">{{ __('Badge') }}</label>
                        <div class="flex items-center gap-3 flex-wrap">
                            <!-- Badge Type Selection -->
                            <div class="flex items-center gap-2">
                                <button aria-label="{{ __('No badge') }}" @click="bioPage.badge = null" 
                                        :class="!bioPage.badge ? 'ring-2 ring-blue-500 active' : ''"
                                        class="option-btn w-8 h-8 rounded-lg transition-all flex items-center justify-center" title="{{ __('No badge') }}">
                                    <svg class="w-4 h-4 editor-text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/>
                                    </svg>
                                </button>
@if (($bioPage->badge ?? null) === 'verified' || auth()->user()?->isAdmin())
                                <button aria-label="{{ __('Verified') }}" @click="bioPage.badge = 'verified'" 
                                        :class="bioPage.badge === 'verified' ? 'ring-2 ring-blue-500 active' : ''"
                                        class="option-btn w-8 h-8 rounded-lg transition-all flex items-center justify-center" title="{{ __('Verified') }}">
                                    <svg class="w-4 h-4" :style="{ color: bioPage.badge_color || '#3b82f6' }" viewBox="0 0 24 24" fill="currentColor">
                                        <path fill-rule="evenodd" d="M8.603 3.799A4.49 4.49 0 0112 2.25c1.357 0 2.573.6 3.397 1.549a4.49 4.49 0 013.498 1.307 4.491 4.491 0 011.307 3.497A4.49 4.49 0 0121.75 12a4.49 4.49 0 01-1.549 3.397 4.491 4.491 0 01-1.307 3.497 4.491 4.491 0 01-3.497 1.307A4.49 4.49 0 0112 21.75a4.49 4.49 0 01-3.397-1.549 4.49 4.49 0 01-3.498-1.306 4.491 4.491 0 01-1.307-3.498A4.49 4.49 0 012.25 12c0-1.357.6-2.573 1.549-3.397a4.49 4.49 0 011.307-3.497 4.49 4.49 0 013.497-1.307zm7.007 6.387a.75.75 0 10-1.22-.872l-3.236 4.53L9.53 12.22a.75.75 0 00-1.06 1.06l2.25 2.25a.75.75 0 001.14-.094l3.75-5.25z" clip-rule="evenodd"/>
                                    </svg>
                                </button>
                                @endif
                                <button aria-label="{{ __('Star') }}" @click="bioPage.badge = 'star'" 
                                        :class="bioPage.badge === 'star' ? 'ring-2 ring-blue-500 active' : ''"
                                        class="option-btn w-8 h-8 rounded-lg transition-all flex items-center justify-center" title="{{ __('Star') }}">
                                    <svg class="w-4 h-4" :style="{ color: bioPage.badge_color || '#eab308' }" viewBox="0 0 24 24" fill="currentColor">
                                        <path fill-rule="evenodd" d="M10.788 3.21c.448-1.077 1.976-1.077 2.424 0l2.082 5.007 5.404.433c1.164.093 1.636 1.545.749 2.305l-4.117 3.527 1.257 5.273c.271 1.136-.964 2.033-1.96 1.425L12 18.354 7.373 21.18c-.996.608-2.231-.29-1.96-1.425l1.257-5.273-4.117-3.527c-.887-.76-.415-2.212.749-2.305l5.404-.433 2.082-5.006z" clip-rule="evenodd"/>
                                    </svg>
                                </button>
                                <button aria-label="{{ __('Crown') }}" @click="bioPage.badge = 'crown'" 
                                        :class="bioPage.badge === 'crown' ? 'ring-2 ring-blue-500 active' : ''"
                                        class="option-btn w-8 h-8 rounded-lg transition-all flex items-center justify-center" title="{{ __('Crown') }}">
                                    <svg class="w-4 h-4" :style="{ color: bioPage.badge_color || '#f59e0b' }" viewBox="0 0 24 24" fill="currentColor">
                                        <path d="M2 17l2-11 4 5 4-7 4 7 4-5 2 11H2z"/>
                                        <rect x="3" y="18" width="18" height="3" rx="1"/>
                                    </svg>
                                </button>
                                <button aria-label="{{ __('Fire') }}" @click="bioPage.badge = 'fire'" 
                                        :class="bioPage.badge === 'fire' ? 'ring-2 ring-blue-500 active' : ''"
                                        class="option-btn w-8 h-8 rounded-lg transition-all flex items-center justify-center" title="{{ __('Fire') }}">
                                    <svg class="w-4 h-4" :style="{ color: bioPage.badge_color || '#ef4444' }" viewBox="0 0 24 24" fill="currentColor">
                                        <path fill-rule="evenodd" d="M12.963 2.286a.75.75 0 00-1.071-.136 9.742 9.742 0 00-3.539 6.177A7.547 7.547 0 016.648 6.61a.75.75 0 00-1.152.082A9 9 0 1015.68 4.534a7.46 7.46 0 01-2.717-2.248zM15.75 14.25a3.75 3.75 0 11-7.313-1.172c.628.465 1.35.81 2.133 1a5.99 5.99 0 011.925-3.545 3.75 3.75 0 013.255 3.717z" clip-rule="evenodd"/>
                                    </svg>
                                </button>
                            </div>
                            <!-- Color Selection (only visible when badge is selected) -->
                            <template x-if="bioPage.badge">
                                <div class="flex items-center gap-1 ml-2">
                                    <span class="text-xs editor-text-muted mr-1">{{ __('Color') }}</span>
                                    <!-- Rainbow order: Green, Blue, Black, Red, White, Yellow -->
                                    <button aria-label="{{ __('Green') }}" @click="bioPage.badge_color = '#22c55e'" 
                                            :class="bioPage.badge_color === '#22c55e' ? 'ring-2 ring-offset-1 ring-offset-slate-900 ring-white' : ''"
                                            class="w-5 h-5 rounded-full transition-all border border-slate-500/50" style="background-color: #22c55e" title="{{ __('Green') }}"></button>
                                    <button aria-label="{{ __('Blue') }}" @click="bioPage.badge_color = '#3b82f6'" 
                                            :class="bioPage.badge_color === '#3b82f6' || !bioPage.badge_color ? 'ring-2 ring-offset-1 ring-offset-slate-900 ring-white' : ''"
                                            class="w-5 h-5 rounded-full transition-all border border-slate-500/50" style="background-color: #3b82f6" title="{{ __('Blue') }}"></button>
                                    <button aria-label="{{ __('Black') }}" @click="bioPage.badge_color = '#000000'" 
                                            :class="bioPage.badge_color === '#000000' ? 'ring-2 ring-offset-1 ring-offset-slate-900 ring-white' : ''"
                                            class="w-5 h-5 rounded-full transition-all border border-slate-500/50" style="background-color: #000000" title="{{ __('Black') }}"></button>
                                    <button aria-label="{{ __('Red') }}" @click="bioPage.badge_color = '#ef4444'" 
                                            :class="bioPage.badge_color === '#ef4444' ? 'ring-2 ring-offset-1 ring-offset-slate-900 ring-white' : ''"
                                            class="w-5 h-5 rounded-full transition-all border border-slate-500/50" style="background-color: #ef4444" title="{{ __('Red') }}"></button>
                                    <button aria-label="{{ __('White') }}" @click="bioPage.badge_color = '#ffffff'" 
                                            :class="bioPage.badge_color === '#ffffff' ? 'ring-2 ring-offset-1 ring-offset-slate-900 ring-blue-500' : ''"
                                            class="w-5 h-5 rounded-full bg-white transition-all border border-slate-400" title="{{ __('White') }}"></button>
                                    <button aria-label="{{ __('Yellow') }}" @click="bioPage.badge_color = '#eab308'" 
                                            :class="bioPage.badge_color === '#eab308' ? 'ring-2 ring-offset-1 ring-offset-slate-900 ring-white' : ''"
                                            class="w-5 h-5 rounded-full transition-all border border-slate-500/50" style="background-color: #eab308" title="{{ __('Yellow') }}"></button>
                                    <!-- Color Picker -->
                                    <div class="relative">
                                        <input aria-label="{{ __('Badge color') }}" type="color" x-model="bioPage.badge_color" 
                                               class="w-5 h-5 rounded-full cursor-pointer opacity-0 absolute inset-0 z-10">
                                        <div class="w-5 h-5 rounded-full flex items-center justify-center cursor-pointer" 
                                             style="background: linear-gradient(135deg, #ef4444, #22c55e, #3b82f6); border: 1px solid rgba(255,255,255,0.3);" 
                                             title="{{ __('Custom color') }}">
                                            <span style="font-size: 10px; color: white; font-weight: bold; text-shadow: 0 1px 2px rgba(0,0,0,0.5);">+</span>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
        <!-- QR Code Card -->
        <div class="editor-card" x-data="{ showQR: true }">
            <div class="editor-card-header cursor-pointer" @click="showQR = !showQR">
                <div class="flex items-center gap-2">
                    <svg class="w-5 h-5 editor-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h2M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/>
                    </svg>
                    <h3 class="editor-card-title">{{ __('QR code') }}</h3>
                </div>
                <svg class="w-5 h-5 editor-text-muted transition-transform" :class="{ 'rotate-180': showQR }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                </svg>
            </div>
            <div x-show="showQR" x-collapse class="p-4">
                <div x-data="window.qrGenerator()" x-init="init()">
                    <!-- QR Preview -->
                    <div class="flex justify-center mb-4">
                        <div class="p-3 bg-white rounded-xl overflow-hidden">
                            <div x-ref="qrContainer" class="w-40 h-40 flex items-center justify-center">
                                <div class="editor-text-muted text-xs">{{ __('Loading…') }}</div>
                            </div>
                        </div>
                    </div>
                    <!-- QR Customization -->
                    <div class="space-y-3">
                        <!-- Dot Style & Corner Styles -->
                        <div class="grid grid-cols-3 gap-2">
                            <!-- Dot Style Dropdown -->
                            <div class="form-group">
                                <label for="bfprofil-3" class="form-label text-xs">{{ __('Dot style') }}</label>
                                <div class="relative">
                                    <select id="bfprofil-3" x-model="dotStyle" @change="updateQR(); saveSettings()" 
                                            class="w-full form-input text-xs appearance-none cursor-pointer focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                        <option value="dots">◉ {{ __('Dots') }}</option>
                                        <option value="rounded">● {{ __('Rounded') }}</option>
                                        <option value="classy">◆ {{ __('Classy') }}</option>
                                        <option value="square">■ {{ __('Square') }}</option>
                                        <option value="extra-rounded">⬤ {{ __('Extra') }}</option>
                                    </select>
                                    <svg class="absolute right-2 top-1/2 -translate-y-1/2 w-3 h-3 editor-text-muted pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                    </svg>
                                </div>
                            </div>
                            <!-- Corner Square Dropdown -->
                            <div class="form-group">
                                <label for="bfprofil-4" class="form-label text-xs">{{ __('Corner frame') }}</label>
                                <div class="relative">
                                    <select id="bfprofil-4" x-model="cornerSquareStyle" @change="updateQR(); saveSettings()" 
                                            class="w-full form-input text-xs appearance-none cursor-pointer focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                        <option value="dot">● {{ __('Dot') }}</option>
                                        <option value="extra-rounded">⬤ {{ __('Rounded') }}</option>
                                        <option value="square">▢ {{ __('Square') }}</option>
                                    </select>
                                    <svg class="absolute right-2 top-1/2 -translate-y-1/2 w-3 h-3 editor-text-muted pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                    </svg>
                                </div>
                            </div>
                            <!-- Corner Dot Dropdown -->
                            <div class="form-group">
                                <label for="bfprofil-5" class="form-label text-xs">{{ __('Corner dot') }}</label>
                                <div class="relative">
                                    <select id="bfprofil-5" x-model="cornerDotStyle" @change="updateQR(); saveSettings()" 
                                            class="w-full form-input text-xs appearance-none cursor-pointer focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                        <option value="dot">● {{ __('Dot') }}</option>
                                        <option value="square">▢ {{ __('Square') }}</option>
                                    </select>
                                    <svg class="absolute right-2 top-1/2 -translate-y-1/2 w-3 h-3 editor-text-muted pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                    </svg>
                                </div>
                            </div>
                        </div>
                        <!-- Logo Upload -->
                        <div class="form-group">
                            <label class="form-label text-xs">{{ __('Logo (optional)') }}</label>
                            <div class="flex items-center gap-2">
                                <input aria-label="{{ __('Upload QR logo') }}" type="file" accept="image/png,image/jpeg,image/gif,image/webp,image/bmp,image/svg+xml,.svg" @change="uploadLogo($event)" class="flex-1 text-xs editor-text-muted file:mr-2 file:py-1 file:px-3 file:rounded-lg file:border-0 file:bg-blue-600 file:text-white file:font-medium hover:file:bg-blue-700">
                                <button x-show="logoUrl" @click="removeLogo()" class="px-2 py-1 text-xs bg-red-600 hover:bg-red-700 text-white rounded-lg">×</button>
                            </div>
                            <template x-if="logoUrl">
                                <div class="mt-2 flex items-center gap-2 p-2 rounded-lg" style="background: var(--editor-input-bg);">
                                    <img :src="logoUrl" class="w-8 h-8 rounded-sm object-cover" alt="{{ __('Logo') }}">
                                    <span class="text-xs text-green-400 flex-1">✓ {{ __('Logo saved') }}</span>
                                </div>
                            </template>
                        </div>
                        <!-- Colors -->
                        <div class="grid grid-cols-2 gap-2">
                            <div class="form-group">
                                <label class="form-label text-xs">{{ __('QR color') }}</label>
                                <div class="flex gap-1 flex-wrap items-center">
                                    <template x-for="color in ['#000000', '#1E40AF', '#EF4444', '#10B981', '#8B5CF6']" :key="color">
                                        <button :aria-label="$tr('QR code color :color', { color })" @click="setColor(color)" 
                                                :class="{ 'ring-2 ring-blue-500': qrColor === color }"
                                                :style="{ backgroundColor: color }"
                                                data-swatch data-hit class="w-5 h-5 rounded-sm "></button>
                                    </template>
                                    <div class="relative">
                                        <input aria-label="{{ __('QR color') }}" type="color" x-model="qrColor" @input="debouncedUpdateQR()" 
                                               class="w-5 h-5 rounded-sm cursor-pointer opacity-0 absolute inset-0 z-10">
                                        <div class="w-5 h-5 rounded-sm flex items-center justify-center cursor-pointer" style="background: linear-gradient(135deg, #ef4444, #22c55e, #3b82f6); border: 1px solid rgba(255,255,255,0.3);">
                                            <span style="font-size: 12px; color: white; font-weight: bold; text-shadow: 0 1px 2px rgba(0,0,0,0.5);">+</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="form-label text-xs">{{ __('Background') }}</label>
                                <div class="flex gap-1 flex-wrap items-center">
                                    <template x-for="color in ['#ffffff', '#F3F4F6', '#FEF3C7', '#DBEAFE', '#FEE2E2']" :key="color">
                                        <button :aria-label="$tr('QR code background :color', { color })" @click="setBgColor(color)" 
                                                :class="{ 'ring-2 ring-blue-500': bgColor === color }"
                                                :style="{ backgroundColor: color }"
                                                data-swatch data-hit class="w-5 h-5 rounded-sm "></button>
                                    </template>
                                    <div class="relative">
                                        <input aria-label="{{ __('QR code background') }}" type="color" x-model="bgColor" @input="debouncedUpdateQR()" 
                                               class="w-5 h-5 rounded-sm cursor-pointer opacity-0 absolute inset-0 z-10">
                                        <div class="w-5 h-5 rounded-sm flex items-center justify-center cursor-pointer" style="background: linear-gradient(135deg, #eab308, #ec4899, #06b6d4); border: 1px solid rgba(255,255,255,0.3);">
                                            <span style="font-size: 12px; color: white; font-weight: bold; text-shadow: 0 1px 2px rgba(0,0,0,0.5);">+</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <!-- Download Button -->
                        <div class="flex gap-2">
                            <button @click="downloadQR('png')" class="flex-1 btn btn-secondary text-xs py-2">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                                </svg>
                                PNG
                            </button>
                            <button @click="downloadQR('svg')" class="flex-1 btn btn-secondary text-xs py-2">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                                </svg>
                                SVG
                            </button>
                        </div>
                        <!-- Save QR Design Button -->
                        <button @click="saveQrDesign()" class="btn btn-primary text-xs py-1.5 px-3 mt-1">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                            </svg>
                            {{ __('Save') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@push('styles')
<script nonce="{{ Vite::cspNonce() }}">
window.qrGenerator = function() {
    return {
        qrColor: '#000000',
        bgColor: '#ffffff',
        dotStyle: 'rounded-sm',
        cornerSquareStyle: 'extra-rounded',
        cornerDotStyle: 'dot',
        logoUrl: null,
        qrCodeInstance: null,
        qrLoaded: false,
        updateTimer: null,
        getBioPage() {
            // Try multiple ways to access bioPage
            if (window.bioEditorData?.bioPage) {
                return window.bioEditorData.bioPage;
            }
            // Try parent scope
            let el = this.$el;
            while (el) {
                if (el._x_dataStack) {
                    for (const data of el._x_dataStack) {
                        if (data.bioPage) return data.bioPage;
                    }
                }
                el = el.parentElement;
            }
            return {};
        },
        init() {
            // The QR library is our own lazy file, loaded when this tab first needs it
            window.loadQr().then(() => {
                this.qrLoaded = true;
                this.loadSettings();
                this.createQR();
            });
        },
        loadSettings() {
            const bioPage = this.getBioPage();
            const qrSettings = bioPage?.qr_settings || {};
            this.qrColor = qrSettings.dotsOptions?.color || qrSettings.color || '#000000';
            this.bgColor = qrSettings.backgroundOptions?.color || qrSettings.bg_color || '#ffffff';
            this.dotStyle = qrSettings.dotsOptions?.type || qrSettings.dot_style || 'rounded-sm';
            this.cornerSquareStyle = qrSettings.cornersSquareOptions?.type || qrSettings.corner_style || 'extra-rounded';
            this.cornerDotStyle = qrSettings.cornersDotOptions?.type || 'dot';
            this.logoUrl = qrSettings.image || qrSettings.logo_url || null;
        },
        saveSettings() {
            const bioPage = this.getBioPage();
            if (bioPage) {
                bioPage.qr_settings = {
                    dotsOptions: { color: this.qrColor, type: this.dotStyle },
                    backgroundOptions: { color: this.bgColor },
                    cornersSquareOptions: { color: this.qrColor, type: this.cornerSquareStyle },
                    cornersDotOptions: { color: this.qrColor, type: this.cornerDotStyle },
                    image: this.logoUrl
                };
            }
        },
        saveQrDesign() {
            // Update local settings
            this.saveSettings();
            // Find parent Alpine scope and trigger saveBioPage
            let el = this.$el;
            while (el) {
                if (el._x_dataStack) {
                    for (const data of el._x_dataStack) {
                        if (typeof data.saveBioPage === 'function') {
                            data.saveBioPage();
                            this.showQrNotification(@js(__('QR design saved')), 'success');
                            return;
                        }
                    }
                }
                el = el.parentElement;
            }
            // Fallback notification
            this.showQrNotification(@js(__('The QR design is not saved yet. Press Save to keep it.')), 'info');
        },
        generateQR() {
            if (!this.qrLoaded) return;
            this.createQR();
        },
        createQR() {
            if (typeof QRCodeStyling === 'undefined') return;
            const bioPage = this.getBioPage();
            const url = '{{ public_url('b') }}/' + (bioPage?.slug || 'preview');
            this.qrCodeInstance = new QRCodeStyling({
                width: 160,
                height: 160,
                type: 'svg',
                data: url,
                dotsOptions: {
                    color: this.qrColor,
                    type: this.dotStyle
                },
                backgroundOptions: {
                    color: this.bgColor
                },
                cornersSquareOptions: {
                    color: this.qrColor,
                    type: this.cornerSquareStyle
                },
                cornersDotOptions: {
                    color: this.qrColor,
                    type: this.cornerDotStyle
                },
                imageOptions: {
                    crossOrigin: 'anonymous',
                    margin: 5,
                    imageSize: 0.4
                },
                image: this.logoUrl || undefined
            });
            if (this.$refs.qrContainer) {
                this.$refs.qrContainer.innerHTML = '';
                this.qrCodeInstance.append(this.$refs.qrContainer);
            }
        },
        setColor(color) {
            this.qrColor = color;
            this.updateQR();
            this.saveSettings();
        },
        setBgColor(color) {
            this.bgColor = color;
            this.updateQR();
            this.saveSettings();
        },
        updateQR() {
            if (this.qrCodeInstance) {
                this.qrCodeInstance.update({
                    dotsOptions: {
                        color: this.qrColor,
                        type: this.dotStyle
                    },
                    backgroundOptions: {
                        color: this.bgColor
                    },
                    cornersSquareOptions: {
                        type: this.cornerSquareStyle
                    },
                    cornersDotOptions: {
                        type: this.cornerDotStyle
                    },
                    image: this.logoUrl || undefined
                });
            }
        },
        // Debounced version untuk color picker
        debouncedUpdateQR() {
            if (this.updateTimer) clearTimeout(this.updateTimer);
            this.updateTimer = setTimeout(() => {
                this.updateQR();
                this.saveSettings();
            }, 100);
        },
        async uploadLogo(event) {
            const file = event.target.files[0];
            if (!file) return;
            const bioPage = this.getBioPage();
            if (!bioPage?.id) {
                this.showQrNotification(@js(__('Upload failed')), 'error');
                return;
            }
            if (file.size > {{ \Hop\Bio\Support\UploadLimits::bytes()['logo'] }}) {
                this.showQrNotification(@js(\Hop\Bio\Support\UploadLimits::message('logo')), 'error');
                event.target.value = '';
                return;
            }
            // Validate file type
            if (!file.type.startsWith('image/')) {
                this.showQrNotification(@js(__('Choose a picture file.')), 'error');
                event.target.value = '';
                return;
            }
            // The upload saves the page (its revision changes), so it takes the editor's save lane like the avatar does.
            const editorEl = this.$el.closest('.bio-editor');
            const editor = editorEl ? Alpine.$data(editorEl) : null;
            if (editor?._saveInFlight) {
                this.showQrNotification(@js(__('Please wait for the current save, then upload the logo.')), 'info');
                event.target.value = '';
                return;
            }
            if (editor) editor._saveInFlight = true;
            const formData = new FormData();
            formData.append('logo', file);
            try {
                // The route takes the page's (saved) slug, like every other editor request; the id gave a 404.
                const response = await fetch(window.bioEditorUrl('/upload-qr-logo'), {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json'
                    }
                });
                const result = await response.json().catch(() => ({}));
                if (response.ok && result.success) {
                    this.logoUrl = result.logo_url;
                    if (this.qrCodeInstance) {
                        this.qrCodeInstance.update({ image: this.logoUrl });
                    }
                    // The upload saved the page, so the editor's next save must start from this version (no false 409).
                    editor?.noteRevision?.(result.page_updated_at);
                    this.saveSettings();
                    this.showQrNotification(@js(__('Uploaded')), 'success');
                } else {
                    this.showQrNotification(@js(__('Failed to upload: :reason')).replace(':reason', result.errors?.logo?.[0] || (response.status === 413 ? @js(__('The file is too large.')) : result.message || @js(__('Unknown error')))), 'error');
                }
            } catch (error) {
                console.error('Upload error:', error);
                this.showQrNotification(@js(__('Upload failed')), 'error');
            }
            event.target.value = '';
            if (editor) {
                editor._saveInFlight = false;
                if (editor._saveQueued) { editor._saveQueued = false; editor.saveBioPage(); }
            }
        },
        showQrNotification(message, type = 'info') {
            const notification = document.createElement('div');
            notification.className = `fixed bottom-4 right-4 z-200 px-4 py-2 rounded-lg shadow-lg text-white text-sm ${type === 'success' ? 'bg-green-600' : type === 'error' ? 'bg-red-600' : 'bg-blue-600'}`;
            notification.textContent = message;
            document.body.appendChild(notification);
            setTimeout(() => notification.remove(), 3000);
        },
        removeLogo() {
            this.logoUrl = null;
            if (this.qrCodeInstance) {
                this.qrCodeInstance.update({ image: undefined });
            }
            this.saveSettings();
        },
        async downloadQR(extension) {
            const bioPage = this.getBioPage();
            if (!this.qrCodeInstance) return;
            const url = '{{ public_url('b') }}/' + (bioPage?.slug || 'bio');
            const qrSize = 400;
            const padding = 40;
            const totalSize = qrSize + (padding * 2);
            // Buat temporary QR untuk download dengan ukuran besar
            const downloadQR = new QRCodeStyling({
                width: qrSize,
                height: qrSize,
                type: 'canvas',
                data: url,
                dotsOptions: {
                    color: this.qrColor,
                    type: this.dotStyle
                },
                backgroundOptions: {
                    color: 'transparent'
                },
                cornersSquareOptions: {
                    type: this.cornerSquareStyle
                },
                cornersDotOptions: {
                    type: this.cornerDotStyle
                },
                imageOptions: {
                    crossOrigin: 'anonymous',
                    margin: 10,
                    imageSize: 0.4
                },
                image: this.logoUrl || undefined
            });
            try {
                if (extension === 'svg') {
                    await downloadQR.download({ 
                        name: 'qr-' + (bioPage?.slug || 'bio'), 
                        extension: 'svg' 
                    });
                } else {
                    // Get raw canvas blob dari QRCodeStyling
                    const blob = await downloadQR.getRawData('png');
                    if (!blob) {
                        throw new Error(@js(__('Failed to generate QR code')));
                    }
                    // Create image dari blob
                    const img = new Image();
                    const blobUrl = URL.createObjectURL(blob);
                    await new Promise((resolve, reject) => {
                        img.onload = resolve;
                        img.onerror = reject;
                        img.src = blobUrl;
                    });
                    // Buat canvas dengan padding dan background
                    const paddedCanvas = document.createElement('canvas');
                    paddedCanvas.width = totalSize;
                    paddedCanvas.height = totalSize;
                    const ctx = paddedCanvas.getContext('2d');
                    // Fill background
                    ctx.fillStyle = this.bgColor;
                    ctx.fillRect(0, 0, totalSize, totalSize);
                    // Draw QR di tengah dengan padding
                    ctx.drawImage(img, padding, padding, qrSize, qrSize);
                    // Cleanup blob URL
                    URL.revokeObjectURL(blobUrl);
                    // Download
                    const link = document.createElement('a');
                    link.download = 'qr-' + (bioPage?.slug || 'bio') + '.' + extension;
                    link.href = paddedCanvas.toDataURL('image/' + (extension === 'png' ? 'png' : 'jpeg'), 1.0);
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                }
                this.showQrNotification(@js(__('QR code downloaded')), 'success');
            } catch (error) {
                console.error('Download QR error:', error);
                this.showQrNotification(@js(__('Failed to download QR code')), 'error');
            }
        }
    };
}
</script>
@endpush
