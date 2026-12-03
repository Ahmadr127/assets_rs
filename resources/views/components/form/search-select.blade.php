@props([
    'label' => null,
    'name',
    'id' => null,
    'options' => [],
    'value' => '',
    'placeholder' => 'Pilih...',
    'required' => false,
    'searchable' => true,
    'clearable' => false,
    'maxResults' => 50,
    'searchPlaceholder' => 'Cari...',
    // Mode remote: bila diisi, opsi diambil dari endpoint JSON (?q=...) alih-alih
    // dari daftar statis. Dipakai untuk data besar seperti user (ratusan baris).
    'searchUrl' => null,
    'initialText' => null,
    'minChars' => 2,
    // Ukuran tampilan: 'md' (default) atau 'sm' agar bisa disejajarkan dengan
    // input teks compact (px-3 py-1.5 text-xs) pada baris filter.
    'size' => 'md',
])

@php
    $fieldId = $id ?: $name;
    // Opsi selalu berupa map [value => label]; dijadikan list agar aman untuk
    // nilai yang sama-sama numerik.
    $optionList = collect($options)
        ->map(fn ($label, $optionValue) => ['value' => (string) $optionValue, 'label' => (string) $label])
        ->values()
        ->all();
    $selected = (string) old($name, $value);
    $isRemote = filled($searchUrl);
    $isSmall = $size === 'sm';
    $labelClass = $isSmall
        ? 'block text-xs font-medium text-gray-700 mb-1'
        : 'block text-sm font-medium text-gray-700 mb-1';
    $buttonClass = $isSmall
        ? 'relative w-full bg-white border rounded pl-2 pr-8 py-1.5 text-left cursor-pointer focus:outline-none focus:ring-1 focus:ring-indigo-500 focus:border-indigo-500 text-xs'
        : 'relative w-full bg-white border rounded-md pl-3 pr-10 py-2 text-left cursor-pointer focus:outline-none focus:ring-1 focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm';
    $chevronClass = $isSmall ? 'h-4 w-4 text-gray-400' : 'h-5 w-5 text-gray-400';
    $panelClass = $isSmall
        ? 'absolute z-50 mt-1 w-full bg-white shadow-lg max-h-60 rounded border border-gray-200 py-1 text-xs overflow-auto focus:outline-none'
        : 'absolute z-50 mt-1 w-full bg-white shadow-lg max-h-64 rounded-md py-1 text-base ring-1 ring-black ring-opacity-5 overflow-auto focus:outline-none sm:text-sm';
    $searchInputClass = $isSmall
        ? 'block w-full rounded border border-gray-300 bg-white px-2 py-1.5 text-xs leading-5 placeholder:text-gray-400 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500'
        : 'block w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm leading-5 shadow-sm placeholder:text-gray-400 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500';
    $optionClass = $isSmall
        ? 'w-full text-left px-3 py-1.5 text-xs cursor-pointer focus:outline-none'
        : 'w-full text-left px-3 py-2 text-sm cursor-pointer focus:outline-none';
    $statusClass = $isSmall ? 'px-3 py-1.5 text-xs text-gray-500' : 'px-3 py-2 text-sm text-gray-500';
@endphp

<div x-data="searchSelect({
        options: {{ json_encode($optionList) }},
        initialValue: {{ json_encode($selected) }},
        initialText: {{ json_encode($initialText) }},
        placeholder: {{ json_encode($placeholder) }},
        searchable: {{ $searchable ? 'true' : 'false' }},
        clearable: {{ $clearable ? 'true' : 'false' }},
        maxResults: {{ (int) $maxResults }},
        searchPlaceholder: {{ json_encode($searchPlaceholder) }},
        searchUrl: {{ json_encode($isRemote ? $searchUrl : null) }},
        minChars: {{ (int) $minChars }}
    })" x-init="init()" class="relative">

    @if($label)
        <label for="{{ $fieldId }}" class="{{ $labelClass }}">
            {{ $label }} @if($required)<span class="text-red-500">*</span>@endif
        </label>
    @endif

    {{-- Nilai yang dikirim ke server. --}}
    <input type="hidden" name="{{ $name }}" id="{{ $fieldId }}" x-model="selectedValue" @if($required) required @endif>

    <div class="relative">
        <button type="button"
                @click="toggle()"
                @keydown.enter.prevent="toggle()"
                @keydown.space.prevent="toggle()"
                @keydown.arrow-down.prevent="openAndFocus()"
                @keydown.escape="close()"
                class="{{ $buttonClass }} @error($name) border-red-300 @else border-gray-300 @enderror">

            <span class="block truncate" x-text="displayText" :class="{ 'text-gray-400': !selectedValue }"></span>

            <span class="absolute inset-y-0 right-0 flex items-center pr-2 pointer-events-none">
                <svg class="{{ $chevronClass }} transition-transform duration-200"
                     :class="{ 'rotate-180': open }"
                     xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                </svg>
            </span>
        </button>

        <template x-if="clearable && selectedValue">
            <button type="button" @click.stop="clear()" title="Kosongkan"
                    class="absolute inset-y-0 right-8 flex items-center pr-1">
                <svg class="h-4 w-4 text-gray-400 hover:text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </template>

        <div x-show="open"
             x-cloak
             @click.away="close()"
             x-transition:enter="transition ease-out duration-100"
             x-transition:enter-start="transform opacity-0 scale-95"
             x-transition:enter-end="transform opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-75"
             x-transition:leave-start="transform opacity-100 scale-100"
             x-transition:leave-end="transform opacity-0 scale-95"
             class="{{ $panelClass }}">

            {{-- Input pencarian. Memakai x-show (bukan x-if) agar x-ref selalu
                 tersedia saat openPanel() mencoba memfokuskan input. --}}
            <div x-show="searchable"
                 x-cloak
                 class="sticky top-0 z-10 bg-white border-b border-gray-200 px-2 py-2">
                <input type="text"
                       x-model="searchQuery"
                       x-ref="searchInput"
                       @keydown.enter.prevent="selectFirst()"
                       @keydown.arrow-down.prevent="moveActive(1)"
                       @keydown.arrow-up.prevent="moveActive(-1)"
                       @keydown.escape="close()"
                       :placeholder="searchPlaceholder"
                       autocomplete="off"
                       class="{{ $searchInputClass }}">
            </div>

            <ul class="py-1">
                <template x-if="loading">
                    <li class="{{ $statusClass }}">Memuat...</li>
                </template>

                <template x-if="!loading">
                    <template x-for="(option, index) in visibleOptions" :key="option.value">
                        <li>
                            <button type="button"
                                    @click="select(option.value)"
                                    @mouseenter="activeIndex = index"
                                    :class="{
                                        'bg-indigo-600 text-white': selectedValue === option.value,
                                        'bg-indigo-50 text-gray-900': activeIndex === index && selectedValue !== option.value,
                                        'text-gray-900 hover:bg-gray-100': activeIndex !== index && selectedValue !== option.value
                                    }"
                                    class="{{ $optionClass }}">
                                <span x-text="option.label"></span>
                            </button>
                        </li>
                    </template>
                </template>

                <template x-if="!loading && visibleOptions.length === 0">
                    <li class="{{ $statusClass }}">
                        <span x-show="isRemote() && searchQuery.trim().length < minChars"
                              x-text="'Ketik minimal ' + minChars + ' karakter untuk mencari.'"></span>
                        <span x-show="!isRemote() || searchQuery.trim().length >= minChars">Tidak ada hasil ditemukan</span>
                    </li>
                </template>

                <template x-if="!loading && filteredOptions.length > visibleOptions.length">
                    <li class="px-3 py-2 text-xs text-gray-500 border-t border-gray-100">
                        Menampilkan <span x-text="visibleOptions.length"></span> dari
                        <span x-text="filteredOptions.length"></span> pilihan. Ketik untuk mempersempit.
                    </li>
                </template>
            </ul>
        </div>
    </div>

    @error($name)
        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
    @enderror

    <script>
        if (typeof window.searchSelect !== 'function') {
            window.searchSelect = function (config) {
                return {
                    allOptions: config.options || [],
                    filteredOptions: [],
                    visibleOptions: [],
                    selectedValue: config.initialValue ? String(config.initialValue) : '',
                    searchQuery: '',
                    activeIndex: -1,
                    open: false,
                    loading: false,
                    searchable: !!config.searchable,
                    clearable: !!config.clearable,
                    maxResults: config.maxResults || 50,
                    placeholder: config.placeholder || '',
                    searchPlaceholder: config.searchPlaceholder || 'Cari...',
                    searchUrl: config.searchUrl || null,
                    minChars: config.minChars || 2,
                    displayText: '',
                    requestToken: 0,

                    init() {
                        // Mode remote: tampilkan label awal dari server, lalu
                        // biarkan pencarian mengambil opsi dari endpoint.
                        if (this.isRemote()) {
                            this.allOptions = this.selectedValue && config.initialText
                                ? [{ value: this.selectedValue, label: config.initialText }]
                                : [];
                        }

                        this.filteredOptions = this.allOptions;
                        this.updateVisible();
                        this.updateDisplayText();
                        this.$watch('searchQuery', () => this.filterOptions());
                    },

                    isRemote() {
                        return this.searchUrl !== null && this.searchUrl !== '';
                    },

                    labelFor(value) {
                        const found = this.allOptions.find(o => o.value === String(value));
                        return found ? found.label : '';
                    },

                    updateDisplayText() {
                        this.displayText = this.selectedValue
                            ? (this.labelFor(this.selectedValue) || this.placeholder)
                            : this.placeholder;
                    },

                    filterOptions() {
                        if (this.isRemote()) {
                            this.remoteSearch();

                            return;
                        }

                        const q = this.searchQuery.trim().toLowerCase();
                        this.filteredOptions = q === ''
                            ? this.allOptions
                            : this.allOptions.filter(o => o.label.toLowerCase().includes(q));
                        this.activeIndex = -1;
                        this.updateVisible();
                    },

                    async remoteSearch() {
                        const q = this.searchQuery.trim();

                        if (q.length < this.minChars) {
                            this.filteredOptions = [];
                            this.updateVisible();

                            return;
                        }

                        const token = ++this.requestToken;
                        this.loading = true;

                        try {
                            const url = new URL(this.searchUrl, window.location.origin);
                            url.searchParams.set('q', q);

                            const res = await fetch(url, {
                                headers: {
                                    'Accept': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest'
                                },
                                credentials: 'same-origin'
                            });

                            if (!res.ok) throw new Error('Request failed');

                            const data = await res.json();
                            const items = data.data || [];

                            // Abaikan respons lama bila query sudah berubah.
                            if (token !== this.requestToken) return;

                            this.filteredOptions = items.map(item => ({
                                value: String(item.id),
                                label: item.text || item.nama_lengkap || String(item.id)
                            }));

                            // Simpan agar label pilihan terpilih tetap terbaca.
                            this.allOptions = this.filteredOptions.slice();
                            this.activeIndex = -1;
                            this.updateVisible();
                        } catch (e) {
                            if (token === this.requestToken) {
                                this.filteredOptions = [];
                                this.updateVisible();
                            }
                        } finally {
                            if (token === this.requestToken) this.loading = false;
                        }
                    },

                    updateVisible() {
                        this.visibleOptions = this.filteredOptions.slice(0, this.maxResults);
                    },

                    toggle() {
                        this.open ? this.close() : this.openPanel();
                    },

                    openPanel() {
                        this.open = true;
                        this.searchQuery = '';
                        this.filterOptions();
                        this.$nextTick(() => {
                            if (this.searchable && this.$refs.searchInput) {
                                this.$refs.searchInput.focus();
                            }
                        });
                    },

                    openAndFocus() {
                        if (!this.open) this.openPanel();
                        this.moveActive(1);
                    },

                    close() {
                        this.open = false;
                        this.searchQuery = '';
                        this.activeIndex = -1;
                        this.filteredOptions = this.allOptions;
                        this.updateVisible();
                    },

                    select(value) {
                        this.selectedValue = String(value);
                        this.updateDisplayText();
                        this.close();
                    },

                    clear() {
                        this.selectedValue = '';
                        this.updateDisplayText();
                    },

                    selectFirst() {
                        if (this.visibleOptions.length > 0) {
                            this.select(this.visibleOptions[0].value);
                        }
                    },

                    moveActive(step) {
                        if (!this.open) this.openPanel();
                        if (this.visibleOptions.length === 0) return;
                        const next = this.activeIndex + step;
                        this.activeIndex = next < 0
                            ? this.visibleOptions.length - 1
                            : (next >= this.visibleOptions.length ? 0 : next);
                        this.$nextTick(() => {
                            const el = this.$el.querySelector('li button.bg-indigo-50');
                            if (el && el.scrollIntoView) el.scrollIntoView({ block: 'nearest' });
                        });
                    }
                };
            };
        }
    </script>
</div>
