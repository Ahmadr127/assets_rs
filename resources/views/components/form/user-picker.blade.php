@props([
    'label' => 'PIC',
    'name' => 'pic_user_id',
    'value' => '',
    'text' => '',
    'placeholder' => 'Cari nama, NIP, atau username...',
    'required' => false,
    'disabled' => false,
])

<div x-data="userPicker({
        name: '{{ $name }}',
        initialId: '{{ (string) old($name, $value) }}',
        initialText: @js(old($name . '_text', $text)),
        placeholder: @js($placeholder),
        searchUrl: '{{ route('lookup.users', absolute: false) }}'
    })" x-init="initWatchers()" class="relative">
    @if($label)
        <label class="block text-sm font-medium text-gray-700 mb-1">
            {{ $label }} @if($required)<span class="text-red-500">*</span>@endif
        </label>
    @endif

    <input type="hidden" name="{{ $name }}" x-model="selectedId" @if($required) required @endif>
    <input type="hidden" name="{{ $name }}_text" x-model="query">
    <input type="text"
           x-model="query"
           @input.debounce.300ms="search()"
           @keydown.enter.prevent="autoSelectExact()"
           @keydown.escape="open = false"
           @blur="autoSelectExact()"
           @if($disabled) disabled @endif
           :placeholder="placeholder"
           autocomplete="off"
           class="block w-full px-3 py-2 border border-gray-300 rounded-md leading-5 bg-white focus:outline-none focus:ring-1 focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm @error($name) border-red-300 @enderror">

    <div x-show="open" @click.away="open=false" class="absolute z-30 mt-1 w-full bg-white border border-gray-200 rounded-md shadow-lg max-h-60 overflow-auto">
        <template x-if="loading">
            <div class="p-3 text-sm text-gray-500">Memuat...</div>
        </template>
        <template x-if="!loading && results.length === 0 && query.trim() !== ''">
            <div class="p-3 text-sm text-gray-500">User tidak ditemukan.</div>
        </template>
        <ul>
            <template x-for="item in results" :key="item.id">
                <li>
                    <button type="button"
                            class="w-full text-left px-3 py-2 hover:bg-gray-50 text-sm"
                            @click="select(item)">
                        <span class="block font-medium text-gray-900" x-text="item.nama_lengkap"></span>
                        <span class="block text-xs text-gray-500" x-text="[item.nip, item.unit].filter(Boolean).join(' · ')"></span>
                    </button>
                </li>
            </template>
        </ul>
    </div>

    <template x-if="error">
        <p class="mt-1 text-sm text-red-600" x-text="error"></p>
    </template>

    @error($name)
        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
    @enderror

    <script>
        function userPicker(cfg) {
            return {
                name: cfg.name,
                searchUrl: cfg.searchUrl,
                selectedId: cfg.initialId || '',
                query: cfg.initialText || '',
                placeholder: cfg.placeholder || '',
                open: false,
                loading: false,
                results: [],
                error: '',
                norm(s) { return (s || '').toString().trim().toLowerCase(); },
                initWatchers() {
                    this.$watch('query', (val) => {
                        const selected = this.results.find(r => r.id == this.selectedId);
                        const selectedText = selected ? selected.text : '';
                        if (!selected || this.norm(selectedText) !== this.norm(val)) {
                            this.selectedId = '';
                        }
                        this.error = '';
                    });
                },
                async search() {
                    this.error = '';
                    this.results = [];
                    if (this.query.trim().length < 2) {
                        this.open = false;
                        return;
                    }
                    this.loading = true;
                    this.open = true;
                    try {
                        const url = new URL(this.searchUrl, window.location.origin);
                        url.searchParams.set('q', this.query.trim());
                        const res = await fetch(url, {
                            method: 'GET',
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                            credentials: 'same-origin'
                        });
                        if (!res.ok) throw new Error('Request failed');
                        const data = await res.json();
                        this.results = data.data || [];
                    } catch (e) {
                        this.error = 'Gagal memuat user.';
                    } finally {
                        this.loading = false;
                    }
                },
                select(item) {
                    this.selectedId = item.id;
                    this.query = item.text;
                    this.open = false;
                    this.error = '';
                },
                async autoSelectExact() {
                    const q = this.norm(this.query);
                    if (!q) return;
                    if (!this.results || this.results.length === 0) {
                        await this.search();
                    }
                    const exact = this.results.find(r =>
                        this.norm(r.text) === q || this.norm(r.nama_lengkap) === q
                    );
                    if (exact) this.select(exact);
                }
            }
        }
    </script>
</div>
