@extends('admin.layouts.admin')

@section('header_title', 'Formulir Pendaftaran')

@php use App\Models\EventFormField; @endphp

@section('content')

@if(session('success'))
    <div class="mb-6 bg-green-50 border border-green-200 text-green-800 px-4 py-3 rounded-lg text-sm">
        {{ session('success') }}
    </div>
@endif
@if(session('error'))
    <div class="mb-6 bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-lg text-sm">
        {{ session('error') }}
    </div>
@endif
@if($errors->any())
    <div class="mb-6 bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-lg text-sm">
        <ul class="list-disc list-inside space-y-1">
            @foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach
        </ul>
    </div>
@endif

{{-- Konteks event & tab navigasi --}}
@include('admin.partials.event-subnav', ['activeTab' => 'forms', 'event' => $event])

{{-- Catatan: seluruh field boleh dimatikan, tapi empat di antaranya punya efek samping --}}
<div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-6 mb-6">
    <h3 class="font-bold text-slate-800 mb-1">Semua isian ada di tangan Anda</h3>
    <p class="text-xs text-slate-500 mb-4">
        Tidak ada field yang dipaksakan. Matikan yang tidak dibutuhkan event ini, atau ubah dari wajib jadi
        opsional. Empat field berikut tetap boleh dimatikan, hanya perlu Anda tahu efeknya:
    </p>
    <ul class="space-y-2">
        @foreach(EventFormField::CORE_FIELD_NOTES as $key => $catatan)
            <li class="flex items-start gap-2.5 text-xs text-slate-600">
                <span class="bg-amber-50 text-amber-700 px-2 py-0.5 rounded font-semibold whitespace-nowrap mt-px">
                    {{ EventFormField::CORE_FIELDS[$key]['label'] }}
                </span>
                <span class="leading-relaxed">{{ $catatan }}</span>
            </li>
        @endforeach
    </ul>
</div>

{{-- Field bawaan yang bisa diatur --}}
<div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden mb-6">
    <div class="p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h3 class="font-bold text-slate-800">Data bawaan</h3>
            <p class="text-xs text-slate-500 mt-1">
                Matikan yang tidak dibutuhkan event ini, atau ubah dari wajib jadi opsional.
                Centang <strong>Aktif</strong>/<strong>Wajib</strong> otomatis tersimpan langsung, atau klik <strong>Simpan Semua</strong> jika mengubah teks/urutan.
            </p>
        </div>
        <button type="button" onclick="submitBulkFormFields()"
            class="bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors whitespace-nowrap shrink-0 shadow-xs">
            Simpan Semua Perubahan
        </button>
    </div>

    <div class="divide-y divide-slate-100">
        @foreach($coreFields as $field)
            <form method="POST" action="{{ route('admin.form-fields.update', $field->id) }}"
                data-field-row data-field-id="{{ $field->id }}" data-is-core="1"
                class="p-6 flex flex-col lg:flex-row lg:items-end gap-4 transition-colors {{ $field->enabled ? '' : 'bg-slate-50/70 opacity-65' }}">
                @csrf
                @method('PUT')

                <div class="flex-1 grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-500 mb-1">Label</label>
                        <input type="text" name="label" value="{{ $field->label }}" required
                            class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <p class="text-[11px] text-slate-400 mt-1 flex items-center gap-2">
                            <span><span class="font-mono">{{ $field->key }}</span> · {{ $field->type }}</span>
                            <span data-status-badge class="hidden text-[11px] font-semibold px-2 py-0.5 rounded"></span>
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-500 mb-1">Keterangan bantu (opsional)</label>
                        <input type="text" name="help_text" value="{{ $field->help_text }}"
                            class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-500 mb-1">Urutan</label>
                        <input type="number" name="sort_order" value="{{ $field->sort_order }}" min="0"
                            class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-4 sm:gap-5 whitespace-nowrap">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="enabled" value="1" {{ $field->enabled ? 'checked' : '' }}
                            onchange="autoSaveFieldCheckbox(this)"
                            class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                        <span class="text-sm text-slate-600">Aktif</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="required" value="1" {{ $field->required ? 'checked' : '' }}
                            onchange="autoSaveFieldCheckbox(this)"
                            class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                        <span class="text-sm text-slate-600">Wajib</span>
                    </label>
                    <button type="submit"
                        class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors">
                        Simpan
                    </button>
                </div>
            </form>
        @endforeach
    </div>
</div>

{{-- Field tambahan --}}
<div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden mb-6">
    <div class="p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h3 class="font-bold text-slate-800">Pertanyaan tambahan</h3>
            <p class="text-xs text-slate-500 mt-1">
                Pertanyaan khusus event ini. Jawabannya tersimpan pada data peserta dan ikut terbawa saat export CSV.
            </p>
        </div>
        @if($customFields->isNotEmpty())
            <button type="button" onclick="submitBulkFormFields()"
                class="bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors whitespace-nowrap shrink-0 shadow-xs">
                Simpan Semua Perubahan
            </button>
        @endif
    </div>

    @if($customFields->isEmpty())
        <div class="p-6 text-sm text-slate-500">
            Belum ada pertanyaan tambahan. Formulir memakai data bawaan saja.
        </div>
    @else
        <div class="divide-y divide-slate-100">
            @foreach($customFields as $field)
                <div class="p-6 flex flex-col lg:flex-row lg:items-end gap-4 transition-colors {{ $field->enabled ? '' : 'bg-slate-50/70 opacity-65' }}"
                     data-field-wrapper>
                    <form method="POST" action="{{ route('admin.form-fields.update', $field->id) }}"
                        data-field-row data-field-id="{{ $field->id }}" data-is-core="0"
                        class="flex-1 flex flex-col lg:flex-row lg:items-end gap-4">
                        @csrf
                        @method('PUT')

                        <div class="flex-1 grid grid-cols-1 md:grid-cols-4 gap-4">
                            <div>
                                <label class="block text-xs font-medium text-slate-500 mb-1">Pertanyaan</label>
                                <input type="text" name="label" value="{{ $field->label }}" required
                                    class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                                <p class="text-[11px] text-slate-400 mt-1 flex items-center gap-2">
                                    <span class="font-mono">{{ $field->key }}</span>
                                    <span data-status-badge class="hidden text-[11px] font-semibold px-2 py-0.5 rounded"></span>
                                </p>
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-slate-500 mb-1">Tipe</label>
                                <select name="type"
                                    class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                                    @foreach(EventFormField::CUSTOM_TYPES as $value => $label)
                                        <option value="{{ $value }}" {{ $field->type === $value ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-slate-500 mb-1">Keterangan bantu</label>
                                <input type="text" name="help_text" value="{{ $field->help_text }}"
                                    class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-slate-500 mb-1">Urutan</label>
                                <input type="number" name="sort_order" value="{{ $field->sort_order }}" min="0"
                                    class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            </div>

                            @if($categories->isNotEmpty())
                            <div class="md:col-span-4 pt-1">
                                <span class="block text-[11px] font-medium text-slate-500 mb-1.5">
                                    Khusus kategori tertentu <span class="text-slate-400">(kosongkan jika berlaku untuk semua kategori)</span>:
                                </span>
                                <div class="flex flex-wrap gap-3">
                                    @foreach($categories as $cat)
                                        <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 cursor-pointer bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-1">
                                            <input type="checkbox" name="applicable_categories[]" value="{{ $cat->code }}"
                                                {{ in_array($cat->code, $field->applicable_categories ?? [], true) ? 'checked' : '' }}
                                                class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                            <span>{{ $cat->name }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center gap-4 sm:gap-5 whitespace-nowrap">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="enabled" value="1" {{ $field->enabled ? 'checked' : '' }}
                                    onchange="autoSaveFieldCheckbox(this)"
                                    class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                <span class="text-sm text-slate-600">Aktif</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="required" value="1" {{ $field->required ? 'checked' : '' }}
                                    onchange="autoSaveFieldCheckbox(this)"
                                    class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                <span class="text-sm text-slate-600">Wajib</span>
                            </label>
                            <button type="submit"
                                class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors">
                                Simpan
                            </button>
                        </div>
                    </form>

                    <form method="POST" action="{{ route('admin.form-fields.destroy', $field->id) }}"
                        onsubmit="return confirm('Hapus pertanyaan &quot;{{ $field->label }}&quot;? Jawaban peserta yang sudah masuk tetap tersimpan, tapi tidak lagi ditanyakan.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit"
                            class="bg-white border border-red-200 text-red-600 hover:bg-red-50 px-4 py-2 rounded-lg text-sm font-medium transition-colors whitespace-nowrap">
                            Hapus
                        </button>
                    </form>
                </div>
            @endforeach
        </div>
    @endif
</div>

{{-- Tambah field baru --}}
<div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-6">
    <h3 class="font-bold text-slate-800 mb-4">Tambah pertanyaan</h3>

    <form method="POST" action="{{ route('admin.form-fields.store') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="event_id" value="{{ $event->id }}">

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Pertanyaan *</label>
                <input type="text" name="label" value="{{ old('label') }}" required
                    placeholder="contoh: Nama Komunitas Lari"
                    class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Tipe isian *</label>
                <select name="type" required
                    class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    @foreach(EventFormField::CUSTOM_TYPES as $value => $label)
                        <option value="{{ $value }}" {{ old('type') === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Contoh isian (opsional)</label>
                <input type="text" name="placeholder" value="{{ old('placeholder') }}"
                    class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Keterangan bantu (opsional)</label>
                <input type="text" name="help_text" value="{{ old('help_text') }}"
                    class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
        </div>

        @if($categories->isNotEmpty())
        <div class="pt-1">
            <label class="block text-xs font-medium text-slate-500 mb-1.5">
                Khusus kategori tertentu <span class="text-slate-400">(opsional — kosongkan jika tampil untuk semua kategori)</span>
            </label>
            <div class="flex flex-wrap gap-2.5">
                @foreach($categories as $cat)
                    <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 cursor-pointer bg-slate-50 border border-slate-200 rounded-lg px-3 py-1.5">
                        <input type="checkbox" name="applicable_categories[]" value="{{ $cat->code }}"
                            {{ in_array($cat->code, old('applicable_categories', []), true) ? 'checked' : '' }}
                            class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                        <span>{{ $cat->name }}</span>
                    </label>
                @endforeach
            </div>
        </div>
        @endif

        <div class="flex items-center justify-between gap-4 flex-wrap pt-2">
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="required" value="1" {{ old('required') ? 'checked' : '' }}
                    class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                <span class="text-sm text-slate-600">Wajib diisi peserta</span>
            </label>

            <button type="submit"
                class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-2.5 rounded-lg text-sm font-medium transition-colors">
                Tambah ke Formulir
            </button>
        </div>
    </form>
</div>

<form id="bulk-form-fields-form" method="POST" action="{{ route('admin.form-fields.bulk-update') }}" class="hidden">
    @csrf
    @method('PUT')
    <input type="hidden" name="event_id" value="{{ $event->id }}">
    <div id="bulk-form-fields-inputs"></div>
</form>

<script>
    async function autoSaveFieldCheckbox(checkbox) {
        const row = checkbox.closest('form[data-field-row]');
        if (!row) return;

        const fieldId = row.dataset.fieldId;
        const badge = row.querySelector('[data-status-badge]');
        const wrapper = row.closest('[data-field-wrapper]') || row;

        const enabledEl = row.querySelector('input[name="enabled"]');
        const requiredEl = row.querySelector('input[name="required"]');
        const labelEl = row.querySelector('input[name="label"]');
        const helpTextEl = row.querySelector('input[name="help_text"]');
        const sortOrderEl = row.querySelector('input[name="sort_order"]');
        const typeEl = row.querySelector('select[name="type"]');

        const payload = {
            label: labelEl ? labelEl.value : '',
            help_text: helpTextEl ? helpTextEl.value : '',
            sort_order: sortOrderEl ? sortOrderEl.value : '',
            enabled: enabledEl && enabledEl.checked ? 1 : 0,
            required: requiredEl && requiredEl.checked ? 1 : 0,
        };
        if (typeEl) {
            payload.type = typeEl.value;
        }

        if (badge) {
            badge.textContent = 'Menyimpan...';
            badge.className = 'text-[11px] font-semibold px-2 py-0.5 rounded bg-blue-50 text-blue-600';
        }

        try {
            const res = await fetch(row.action, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                },
                body: JSON.stringify(payload),
            });

            const data = await res.json();
            if (!res.ok || !data.success) {
                throw new Error(data.message || 'Gagal menyimpan');
            }

            const isEnabled = Boolean(data.field.enabled);
            wrapper.classList.toggle('bg-slate-50/70', !isEnabled);
            wrapper.classList.toggle('opacity-65', !isEnabled);

            if (badge) {
                badge.textContent = isEnabled ? 'Tersimpan (Aktif)' : 'Tersimpan (Nonaktif)';
                badge.className = 'text-[11px] font-semibold px-2 py-0.5 rounded ' +
                    (isEnabled ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-200 text-slate-600');
                clearTimeout(row._badgeTimer);
                row._badgeTimer = setTimeout(() => {
                    badge.className = 'hidden text-[11px] font-semibold px-2 py-0.5 rounded';
                }, 2500);
            }
        } catch (err) {
            checkbox.checked = !checkbox.checked;
            if (badge) {
                badge.textContent = 'Gagal menyimpan!';
                badge.className = 'text-[11px] font-semibold px-2 py-0.5 rounded bg-red-50 text-red-600';
            }
        }
    }

    function submitBulkFormFields() {
        const container = document.getElementById('bulk-form-fields-inputs');
        container.innerHTML = '';

        const rows = document.querySelectorAll('form[data-field-row]');
        rows.forEach((row, index) => {
            const addInput = (name, value) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = `fields[${index}][${name}]`;
                input.value = value ?? '';
                container.appendChild(input);
            };

            addInput('id', row.dataset.fieldId);
            addInput('label', row.querySelector('input[name="label"]')?.value || '');
            addInput('help_text', row.querySelector('input[name="help_text"]')?.value || '');
            addInput('sort_order', row.querySelector('input[name="sort_order"]')?.value || '0');
            addInput('enabled', row.querySelector('input[name="enabled"]')?.checked ? '1' : '0');
            addInput('required', row.querySelector('input[name="required"]')?.checked ? '1' : '0');

            const typeEl = row.querySelector('select[name="type"]');
            if (typeEl) {
                addInput('type', typeEl.value);
            }

            row.querySelectorAll('input[name="applicable_categories[]"]:checked').forEach(cb => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = `fields[${index}][applicable_categories][]`;
                input.value = cb.value;
                container.appendChild(input);
            });
        });

        document.getElementById('bulk-form-fields-form').submit();
    }
</script>
@endsection
