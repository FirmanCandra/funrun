{{--
    Render satu field peserta pada form pembelian tiket.

    Variabel yang diharapkan:
    - $field : App\Models\EventFormField
    - $i     : indeks peserta (participants[$i][...])
    - $row   : nilai old() untuk peserta ini
--}}
@php
    use App\Models\EventFormField;

    // Field bawaan menempel langsung ke kolom participants, field tambahan
    // dikelompokkan di bawah [custom] agar tidak bertabrakan namanya.
    $name = $field->is_core
        ? "participants[{$i}][{$field->key}]"
        : "participants[{$i}][custom][{$field->key}]";

    $value = $field->is_core
        ? ($row[$field->key] ?? '')
        : ($row['custom'][$field->key] ?? '');

    // Nama peserta pertama diisi otomatis dari akun pemesan.
    if ($field->is_core && $field->key === 'fullname' && $value === '' && $i === 0) {
        $value = auth()->user()->name;
    }

    $inputClass = 'field';
    $selectClass = 'field';
@endphp

<div class="{{ $field->isFullWidth() ? 'md:col-span-2' : '' }}"
     data-field-wrapper
     data-applicable-categories='@json($field->applicable_categories ?? [])'
     data-field-required="{{ $field->required ? '1' : '0' }}">
    @if ($field->type === EventFormField::TYPE_CONSENT)

        <label class="flex items-start gap-3 cursor-pointer bg-gray-50 dark:bg-slate-800/60 border border-line dark:border-slate-700 rounded-btn p-4">
            {{-- Hidden 0 supaya checkbox yang tidak dicentang tetap terkirim. --}}
            <input type="hidden" name="{{ $name }}" value="0">
            <input type="checkbox" name="{{ $name }}" value="1" {{ $value ? 'checked' : '' }}
                {{ $field->required ? 'required' : '' }}
                class="mt-0.5 rounded border-line dark:border-slate-600 text-brand-600 focus:ring-brand-500">
            <span class="text-sm text-ink-900 dark:text-white">
                {{ $field->label }}
                @if ($field->required)<span class="text-red-500">*</span>@endif
                @if ($field->help_text)
                    <span class="block text-xs text-ink-500 dark:text-slate-400 mt-1">{{ $field->help_text }}</span>
                @endif
            </span>
        </label>

    @else

        <label class="label">
            {{ $field->label }}
            @if ($field->required)<span class="text-red-500">*</span>@endif
        </label>

        @if ($field->is_core && $field->key === 'category')
            {{-- Pilihannya kategori milik event ini; kelas category-select dipakai
                 JS untuk menghitung ulang total harga. --}}
            <select name="{{ $name }}" {{ $field->required ? 'required' : '' }} class="category-select {{ $selectClass }}">
                @unless ($field->required)
                    <option value="">— Pilih —</option>
                @endunless
                @foreach ($categories as $cat)
                    <option value="{{ $cat->code }}" {{ (string) $value === (string) $cat->code ? 'selected' : '' }}>
                        {{ $cat->name }} (Rp {{ number_format($cat->price, 0, ',', '.') }})
                    </option>
                @endforeach
            </select>

        @elseif ($field->is_core && $field->key === 'nik')
            <input type="text" name="{{ $name }}" value="{{ $value }}" {{ $field->required ? 'required' : '' }}
                minlength="16" maxlength="16" pattern="[0-9]{16}" inputmode="numeric"
                oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                placeholder="{{ $field->placeholder ?: 'contoh: 3578123456789012' }}"
                class="nik-input {{ $inputClass }}">

        @elseif ($field->is_core && isset(EventFormField::SELECT_OPTIONS[$field->key]))
            <select name="{{ $name }}" {{ $field->required ? 'required' : '' }} class="{{ $selectClass }}">
                @unless ($field->required)
                    <option value="">— Pilih —</option>
                @endunless
                @foreach (EventFormField::SELECT_OPTIONS[$field->key] as $optValue => $optLabel)
                    <option value="{{ $optValue }}" {{ (string) $value === (string) $optValue ? 'selected' : '' }}>
                        {{ $optLabel }}
                    </option>
                @endforeach
            </select>

        @elseif ($field->type === EventFormField::TYPE_TEXTAREA)
            <textarea name="{{ $name }}" rows="2" {{ $field->required ? 'required' : '' }}
                placeholder="{{ $field->placeholder }}" class="{{ $inputClass }}">{{ $value }}</textarea>

        @elseif ($field->type === EventFormField::TYPE_DATE)
            <input type="date" name="{{ $name }}" value="{{ $value }}" {{ $field->required ? 'required' : '' }}
                class="{{ $inputClass }}">

        @elseif ($field->type === EventFormField::TYPE_NUMBER)
            <input type="number" step="any" name="{{ $name }}" value="{{ $value }}"
                {{ $field->required ? 'required' : '' }} placeholder="{{ $field->placeholder }}"
                class="{{ $inputClass }}">

        @elseif ($field->type === EventFormField::TYPE_FILE)
            <div class="rounded-btn border border-line dark:border-slate-700 bg-gray-50 dark:bg-slate-800/60 p-3.5">
                <input type="file" name="{{ $name }}" accept="image/*,.pdf"
                    {{ $field->required ? 'required' : '' }}
                    class="block w-full text-sm text-ink-500 dark:text-slate-400 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-xs file:font-semibold file:bg-brand-600 file:text-white hover:file:bg-brand-700 cursor-pointer">
                <p class="text-[11px] text-ink-500 dark:text-slate-400 mt-1.5">Format JPG, PNG, WEBP, atau PDF. Maksimal 2 MB.</p>
            </div>

        @else
            <input type="text" name="{{ $name }}" value="{{ $value }}" {{ $field->required ? 'required' : '' }}
                placeholder="{{ $field->placeholder }}" class="{{ $inputClass }}">
        @endif

        @if ($field->help_text)
            <p class="text-xs text-ink-500 dark:text-slate-400 mt-1">{{ $field->help_text }}</p>
        @endif

    @endif
</div>
