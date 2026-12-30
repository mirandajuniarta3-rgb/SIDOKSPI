@php
    $selectedLeaf = (string) old('kategori_id', '');
@endphp
<div class="{{ $gridClass }}" data-category-picker>
    <div class="{{ $fieldClass }}">
        <label class="{{ $labelClass }}" for="kategori_utama">Kategori <span class="required">*</span></label>
        <select class="{{ $selectClass }}" id="kategori_utama" data-category-parent required>
            <option value="">Pilih kategori</option>
            @foreach ($kategori as $item)
                <option value="{{ $item->id }}" data-has-children="{{ $item->children->isNotEmpty() ? '1' : '0' }}" @selected($selectedLeaf === (string) $item->id || $item->children->contains(fn ($child) => (string) $child->id === $selectedLeaf))>{{ $item->kode_kategori }} - {{ $item->nama_kategori }}</option>
            @endforeach
        </select>
        @error('kategori_id')
            <small class="{{ $errorClass }}">{{ $message }}</small>
        @enderror
    </div>
    <div class="{{ $fieldClass }}">
        <label class="{{ $labelClass }}" for="subkategori">Subkategori <span class="required" data-child-required hidden>*</span></label>
        <select class="{{ $selectClass }}" id="subkategori" data-category-child disabled>
            <option value="">Pilih kategori dahulu</option>
        </select>
        <small data-category-help aria-live="polite"></small>
    </div>
    <input type="hidden" name="kategori_id" data-category-value value="{{ $selectedLeaf }}">
    <template data-category-options>
        @foreach ($kategori as $item)
            @foreach ($item->children->where('status', 'aktif') as $child)
                <option value="{{ $child->id }}" data-parent="{{ $item->id }}">{{ $child->kode_kategori }} - {{ $child->nama_kategori }}</option>
            @endforeach
        @endforeach
    </template>
</div>
