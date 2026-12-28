<!-- Build Tab Content (formerly Links) -->
<div class="space-y-4">
    <!-- Two Column Layout: Your Blocks + Quick Add -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <!-- Your Blocks (2/3 width) -->
        <div class="lg:col-span-2 editor-card">
            <div class="editor-card-header">
                <h2 class="editor-card-title">{{ __('Your blocks') }}</h2>
                <span class="text-xs editor-text-muted" x-text="$tr('blocks: :count', { count: blocks.length })"></span>
            </div>
            <div class="p-4">
                <button type="button" class="be-add" @click="showAddBlockModal = true">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4" d="M12 5v14M5 12h14"/></svg>
                    {{ __('Add block') }}
                </button>
                <!-- Select mode: tick blocks, then archive, hide, show or delete them together. Outside #blocks-list on
                     purpose: the sortable list holds nothing but its blocks (a child before them shifted every drop). -->
                <style>.be-select-bar button { padding: 6px 12px; border: 1px solid var(--editor-border); border-radius: 999px; font-size: 12px; font-weight: 600; line-height: 1.2; } .be-select-bar button:disabled { opacity: .4; } .be-select-bar button.delete { color: #e11d48; }</style>
                <div class="be-select-bar flex flex-wrap items-center gap-2 mb-3 text-sm" x-show="blocks.length > 0">
                        <button type="button" @click="toggleSelectMode()" class="block-action-btn px-3" x-text="selectMode ? $tr('Done') : $tr('Select')"></button>
                        <button type="button" @click="sortByClicks()" class="block-action-btn px-3" x-show="blocks.length > 1" title="{{ __('Most clicked first, inside each group') }}">{{ __('Sort by clicks') }}</button>
                        <button type="button" @click="undoSort()" class="block-action-btn px-3" x-show="_beforeSort">{{ __('Undo sort') }}</button>
                        <template x-if="selectMode">
                            <div class="flex flex-wrap items-center gap-2">
                                <button type="button" @click="selectAllBlocks()" class="block-action-btn px-3">{{ __('All') }}</button>
                                <span class="editor-text-muted" x-text="$tr('selected: :count', { count: selectedIds.length })"></span>
                                <button type="button" :disabled="!selectedIds.length" @click="bulkSetActive(true)" class="block-action-btn px-3">{{ __('Show') }}</button>
                                <button type="button" :disabled="!selectedIds.length" @click="bulkSetActive(false)" class="block-action-btn px-3">{{ __('Hide') }}</button>
                                <select class="block-action-btn px-2" :disabled="!selectedIds.length || !blocks.some(b => b.type === 'collection')" x-show="blocks.some(b => b.type === 'collection')" @change="bulkMoveToCollection(parseInt($event.target.value, 10)); $event.target.value = ''" aria-label="{{ __('Move the selected blocks to a collection') }}">
                                    <option value="">{{ __('Move to…') }}</option>
                                    <template x-for="c in blocks.filter(b => b.type === 'collection')" :key="c.id"><option :value="c.id" x-text="getBlockDisplayTitle(c)"></option></template>
                                </select>
                                <button type="button" :disabled="!selectedIds.length" @click="bulkArchive()" class="block-action-btn px-3">{{ __('Archive') }}</button>
                                <button type="button" :disabled="!selectedIds.length" @click="bulkDelete($event)" class="block-action-btn delete px-3">{{ __('Delete') }}</button>
                            </div>
                        </template>
                </div>
                <!-- Blocks List (Sortable): only the x-for template and the blocks -->
                <div id="blocks-list" class="space-y-2 mb-4" x-show="blocks.length > 0">
                    <template x-for="(item, idx) in blocks" :key="item._key ?? item.id">
                        <div class="block-item" x-show="!hiddenInCollection(idx)" :data-id="item.id" :data-collection-end="collectionEnd(idx)" :class="{ 'opacity-50': item && !item.is_active && !heldReason(item), 'is-collection': item.type === 'collection', 'in-collection': !!collectionOf(idx), 'is-last-member': !!collectionOf(idx) && (idx + 1 >= blocks.length || ['collection', 'divider'].includes(blocks[idx + 1]?.type)) }">
                            <template x-if="selectMode">
                                <input type="checkbox" class="mr-2" :checked="selectedIds.includes(item.id)" @change="toggleSelected(item.id)" :aria-label="$tr('Select :name', { name: getBlockDisplayTitle(item) })">
                            </template>
                            <!-- Drag Handle -->
                            <div class="block-drag-handle" role="button" tabindex="0"
                                 :aria-label="$tr('Move :name. Use the up and down arrow keys.', { name: getBlockDisplayTitle(item) })"
                                 @keydown.arrow-up.prevent="moveBlock(idx, -1)" @keydown.arrow-down.prevent="moveBlock(idx, 1)">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h16M4 16h16"/>
                                </svg>
                            </div>
                            <!-- Block Icon -->
                            <div class="block-icon" :style="{ backgroundColor: item.brand ? getPlatformColor(item.brand) : getBlockTypeColor(item.type) }">
                                <template x-if="item.custom_icon">
                                    <img :src="item.custom_icon" alt="" class="w-5 h-5 object-contain">
                                </template>
                                <template x-if="!item.custom_icon && item.brand">
                                    <img :src="getPlatformIcon(item.brand)" alt="" class="w-5 h-5" style="filter: brightness(0) invert(1);" data-fallback="hide">
                                </template>
                                <template x-if="!item.custom_icon && !item.brand">
                                    <div x-html="getBlockTypeIcon(item.type)"></div>
                                </template>
                            </div>
                            <!-- Block Content -->
                            <div class="block-content">
                                <div class="text-sm font-medium editor-text flex items-center gap-1 min-w-0"><span class="truncate" x-text="getBlockDisplayTitle(item)"></span><span x-show="scheduleState(item)" class="be-chip shrink-0" :class="scheduleState(item)" x-text="scheduleState(item) === 'scheduled' ? $tr('Scheduled') : $tr('Expired')"></span></div>
                                <p x-show="heldReason(item)" x-cloak class="be-held" x-text="heldReason(item)"></p>
                                <template x-if="item.type === 'collection'">
                                    <div>
                                    <div class="text-xs editor-text-muted truncate">
                                        <span x-text="$tr('blocks: :count', { count: collectionMembers(idx).length }) + ' · ' + (item.settings?.layout === 'grid' ? $tr('grid') : $tr('stack'))"></span>
                                        <span> · {{ __('drop blocks right below to add them') }}</span>
                                    </div>
                                    <button type="button" x-show="collectionMembers(idx).length" @click="toggleCollection(item)" class="be-collection-toggle whitespace-nowrap text-xs font-medium text-indigo-600 hover:underline dark:text-indigo-300"
                                            :aria-expanded="isCollectionOpen(item).toString()"
                                            x-text="(isCollectionOpen(item) ? (collectionMembers(idx).length === 1 ? @js(__('Hide 1 block')) : @js(__('Hide :count blocks'))) : (collectionMembers(idx).length === 1 ? @js(__('Show 1 block')) : @js(__('Show :count blocks')))).replace(':count', collectionMembers(idx).length)"></button>
                                    </div>
                                </template>
                                <template x-if="item.type !== 'collection'">
                                    <div class="text-xs editor-text-muted truncate">
                                        <span x-show="collectionOf(idx)" class="be-in-collection">{!! __('in :collection', ['collection' => '<b x-text="collectionOf(idx) ? getBlockDisplayTitle(collectionOf(idx)) : \'\'"></b>']) !!} · </span><span x-text="isDeadButton(item) ? @js(__('No address yet, so it is not on your page')) : isEmptyBlock(item) ? @js(__('Nothing filled in yet, so it is not on your page')) : (item.url || blockTypeName(item.type, item.brand))" :class="{ 'text-amber-700 dark:text-amber-300': isDeadButton(item) }"></span>
                                    </div>
                                </template>
                            </div>
                            <!-- Block Actions -->
                            <div class="block-actions">
                                <!-- Visibility Toggle -->
                                <label class="toggle-switch" :class="{ 'is-locked': heldReason(item) }">
                                    <input type="checkbox" :checked="item.is_active" :disabled="!!heldReason(item)" @change="toggleBlock(idx)" :aria-label="$tr('Show :name on the page', { name: getBlockDisplayTitle(item) })">
                                    <span class="toggle-slider"></span>
                                </label>
                                <!-- Out of the collection (members) / close the group with a divider (collections) -->
                                <button type="button" x-show="collectionOf(idx)" @click="moveOutOfCollection(idx)" class="block-action-btn" :aria-label="$tr('Move :name out of its collection', { name: getBlockDisplayTitle(item) })" title="{{ __('Move out of collection') }}">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l-4-4m0 0l4-4m-4 4h11a4 4 0 010 8h-1"/></svg>
                                </button>
                                <button type="button" x-show="item.type === 'collection' && collectionMembers(idx).length && !['collection', 'divider'].includes(blocks[collectionMembers(idx).slice(-1)[0] + 1]?.type)" @click="closeCollection(idx)" class="block-action-btn" :aria-label="$tr('Close :name with a divider', { name: getBlockDisplayTitle(item) })" title="{{ __('Close group with a divider') }}">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 12h16M12 4v4m0 8v4"/></svg>
                                </button>
                                <!-- Edit Button -->
                                <button type="button" @click="openBlockEditor(item)" class="block-action-btn" :aria-label="$tr('Edit :block', { block: getBlockDisplayTitle(item) })">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                    </svg>
                                </button>
                                <!-- Archive Button: off the page, clicks kept, can be restored -->
                                <button type="button" x-show="item.id < 1000000000" @click="archiveBlock(idx)" class="block-action-btn" :aria-label="$tr('Archive :name', { name: getBlockDisplayTitle(item) })" title="{{ __('Archive') }}">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 01-2-2V5a1 1 0 011-1h16a1 1 0 011 1v1a2 2 0 01-2 2M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/>
                                    </svg>
                                </button>
                                <!-- Delete Button -->
                                <button type="button" @click="askRemoveBlock(idx, $event)" class="block-action-btn delete" :aria-label="$tr('Delete :name', { name: getBlockDisplayTitle(item) })">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
                <!-- Empty State -->
                <div x-show="blocks.length === 0" class="text-center py-8">
                    <svg class="w-12 h-12 mx-auto editor-text-muted mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
                    </svg>
                    <p class="editor-text-muted">{{ __('No blocks yet.') }}</p>
                    <p class="text-sm editor-text-muted">{{ __('Use “Add block” to create the first one.') }}</p>
                </div>
                <!-- Archived blocks: off the page, restorable -->
                <div x-show="archived.length" class="mt-4 pt-3" style="border-top: 1px solid var(--editor-border);">
                    <button type="button" @click="showArchived = !showArchived" class="text-sm editor-text-muted" x-text="showArchived ? $tr('Hide archived (:count)', { count: archived.length }) : $tr('Show archived (:count)', { count: archived.length })"></button>
                    <div x-show="showArchived" class="mt-2 space-y-2">
                        <template x-for="item in archived" :key="'a' + item.id">
                            <div class="block-item opacity-70" :data-id="item.id">
                                <div class="block-content">
                                    <div class="text-sm font-medium editor-text truncate" x-text="getBlockDisplayTitle(item)"></div>
                                    <div class="text-xs editor-text-muted truncate" x-text="$tr('Archived · clicks kept: :count', { count: item.click_count || 0 })"></div>
                                </div>
                                <div class="block-actions">
                                    <button type="button" @click="restoreBlock(item)" class="block-action-btn px-3 text-sm">{{ __('Restore') }}</button>
                                    <button type="button" @click="deleteArchived(item, $event)" class="block-action-btn delete" :aria-label="$tr('Delete :name', { name: getBlockDisplayTitle(item) })">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
                <!-- Add Block Button -->
                <button @click="showAddBlockModal = true" class="btn btn-outline">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                    </svg>
                    {{ __('Add block') }}
                </button>
            </div>
        </div>
        <!-- Quick Add (1/3 width) -->
        <div class="lg:col-span-1 editor-card h-fit sticky top-4">
            <div class="editor-card-header">
                <h2 class="editor-card-title">{{ __('Quick add') }}</h2>
            </div>
            <div class="p-3">
                <div class="grid grid-cols-2 gap-2">
                    <button @click="addQuickBlock('link')" class="quick-add-btn-mini group">
                        <div class="quick-add-icon-mini bg-blue-500">
                            <img src="/images/quick-add/link.svg" alt="" class="w-5 h-5" style="filter: brightness(0) invert(1);">
                        </div>
                        <span>{{ __('Link') }}</span>
                    </button>
                    <button @click="addQuickBlock('text')" class="quick-add-btn-mini group">
                        <div class="quick-add-icon-mini bg-green-500">
                            <img src="/images/quick-add/text.svg" alt="" class="w-5 h-5" style="filter: brightness(0) invert(1);">
                        </div>
                        <span>{{ __('Text') }}</span>
                    </button>
                    <button @click="addQuickBlock('image')" class="quick-add-btn-mini group">
                        <div class="quick-add-icon-mini" style="background-color: #f43f5e;">
                            <img src="/images/quick-add/image.svg" alt="" class="w-5 h-5" style="filter: brightness(0) invert(1);">
                        </div>
                        <span>{{ __('Image') }}</span>
                    </button>
                    <button @click="addDividerInstant()" class="quick-add-btn-mini group">
                        <div class="quick-add-icon-mini" style="background-color: #64748b;">
                            <img src="/images/quick-add/divider.svg" alt="" class="w-5 h-5" style="filter: brightness(0) invert(1);">
                        </div>
                        <span>{{ __('Divider') }}</span>
                    </button>
                </div>
                <!-- Popular Brands Section -->
                <div class="mt-4 pt-3" style="border-top: 1px solid var(--editor-border);">
                    <p class="text-xs mb-2" style="color: var(--editor-text-muted);">{{ __('Popular') }}</p>
                    <div class="grid grid-cols-3 gap-2">
                        <template x-for="brandId in ['instagram', 'tiktok', 'youtube', 'twitter', 'spotify', 'whatsapp', 'telegram', 'email', 'facebook']" :key="brandId">
                            <button @click="addBrandBlock(brandId)" 
                                    data-tile class="p-2 rounded-lg transition-colors flex flex-col items-center gap-1 hover:[background:var(--editor-hover-bg)]" 
                                    style="border: 1px solid var(--editor-border);"
                                    :title="brands[brandId]?.name"
                                    :aria-label="$tr('Add :name', { name: brands[brandId]?.name || brandId })">
                                <div class="w-8 h-8 rounded-md flex items-center justify-center" 
                                     :style="{ backgroundColor: brands[brandId]?.color || '#6b7280' }">
                                    <img :src="'/images/brands/' + brandId + '.svg'" alt="" class="w-5 h-5" style="filter: brightness(0) invert(1);" data-fallback="hide">
                                </div>
                                <span class="text-[10px] truncate w-full text-center" style="color: var(--editor-text-muted);" x-text="brandId === 'twitter' ? 'X' : (brands[brandId]?.name || brandId)"></span>
                            </button>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<style>
    .quick-add-btn-mini {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 0.375rem;
        padding: 0.625rem;
        background: var(--editor-card-bg);
        border: 1px solid var(--editor-border);
        border-radius: 0.75rem;
        transition: all 0.2s;
        color: var(--editor-text);
        font-size: 0.75rem;
        font-weight: 500;
        min-height: 85px;
    }
    .quick-add-btn-mini:hover {
        background: var(--editor-hover-bg);
        border-color: var(--editor-text-muted);
    }
    .quick-add-btn-mini:hover .quick-add-icon-mini {
        transform: scale(1.05);
    }
    .quick-add-icon-mini {
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        transition: transform 0.2s;
        flex-shrink: 0;
        width: 36px;
        height: 36px;
        border-radius: 10px;
    }
    .quick-add-icon-mini img {
        width: 18px;
        height: 18px;
    }
</style>
