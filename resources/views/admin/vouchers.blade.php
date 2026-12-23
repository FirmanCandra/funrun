@extends('admin.layouts.admin')

@section('header_title', 'Voucher & Diskon')

@section('content')
<div class="space-y-6">
    @if(session('success'))
        <div class="bg-green-50 border border-green-200 text-green-800 px-4 py-3 rounded-xl text-sm">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-sm">
            {{ session('error') }}
        </div>
    @endif
    @if($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-sm">
            <ul class="list-disc list-inside space-y-1">
                @foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach
            </ul>
        </div>
    @endif

    {{-- Form Tambah Voucher --}}
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-6">
        <div class="mb-5">
            <h3 class="font-bold text-lg text-slate-800">Buat Voucher Baru</h3>
            <p class="text-xs text-slate-500 mt-1">
                Pembeli dapat memasukkan kode voucher di halaman checkout untuk mendapatkan potongan harga otomatis.
            </p>
        </div>

        <form method="POST" action="{{ route('admin.vouchers.store') }}" class="space-y-4">
            @csrf

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Kode Voucher *</label>
                    <input type="text" name="code" value="{{ old('code') }}" required
                        placeholder="contoh: XX1 atau PELAJAR20"
                        oninput="this.value = this.value.toUpperCase().replace(/[^A-Z0-9_-]/g, '')"
                        class="w-full border border-slate-200 rounded-lg px-3.5 py-2 text-sm font-mono uppercase text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Keterangan (Opsional)</label>
                    <input type="text" name="name" value="{{ old('name') }}"
                        placeholder="contoh: Diskon Spesial Komunitas"
                        class="w-full border border-slate-200 rounded-lg px-3.5 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Berlaku Untuk Event</label>
                    <select name="event_id" class="w-full border border-slate-200 rounded-lg px-3.5 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">Semua Event</option>
                        @foreach($events as $ev)
                            <option value="{{ $ev->id }}" {{ old('event_id') == $ev->id ? 'selected' : '' }}>{{ $ev->title }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Tipe Potongan *</label>
                    <select name="discount_type" id="create-discount-type" onchange="toggleMaxDiscount('create')"
                        class="w-full border border-slate-200 rounded-lg px-3.5 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="fixed" {{ old('discount_type') === 'fixed' ? 'selected' : '' }}>Nominal Potongan (Rp)</option>
                        <option value="percent" {{ old('discount_type') === 'percent' ? 'selected' : '' }}>Persentase (%)</option>
                        <option value="set_price" {{ old('discount_type') === 'set_price' ? 'selected' : '' }}>Harga Jadi per Tiket (Rp)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Nilai Potongan *</label>
                    <input type="number" name="discount_value" value="{{ old('discount_value') }}" required min="1" step="any"
                        placeholder="contoh: 20000 atau 15"
                        class="w-full border border-slate-200 rounded-lg px-3.5 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>

                <div id="create-max-discount-wrap" class="{{ old('discount_type') === 'percent' ? '' : 'hidden' }}">
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Maks. Potongan Rp (Opsional)</label>
                    <input type="number" name="max_discount" value="{{ old('max_discount') }}" min="0"
                        placeholder="Kosongkan = tanpa batas"
                        class="w-full border border-slate-200 rounded-lg px-3.5 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Minimal Pembelian Rp</label>
                    <input type="number" name="min_purchase" value="{{ old('min_purchase', 0) }}" min="0"
                        class="w-full border border-slate-200 rounded-lg px-3.5 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Kuota Pemakaian (Opsional)</label>
                    <input type="number" name="usage_limit" value="{{ old('usage_limit') }}" min="1"
                        placeholder="Kosongkan = tak terbatas"
                        class="w-full border border-slate-200 rounded-lg px-3.5 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Berlaku Dari (Opsional)</label>
                    <input type="date" name="valid_from" value="{{ old('valid_from') }}"
                        class="w-full border border-slate-200 rounded-lg px-3.5 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Berlaku Sampai (Opsional)</label>
                    <input type="date" name="valid_until" value="{{ old('valid_until') }}"
                        class="w-full border border-slate-200 rounded-lg px-3.5 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>

                <div class="flex items-center justify-between gap-4">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="is_active" value="1" checked class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                        <span class="text-sm text-slate-700 font-medium">Aktif</span>
                    </label>

                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-lg text-sm font-semibold transition-colors whitespace-nowrap">
                        Simpan Voucher
                    </button>
                </div>
            </div>
        </form>
    </div>

    {{-- Daftar Voucher --}}
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
        <div class="p-6 border-b border-slate-100">
            <h3 class="font-bold text-lg text-slate-800">Daftar Voucher ({{ $vouchers->count() }})</h3>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[56rem] text-left text-sm text-slate-600">
                <thead class="bg-slate-50 border-b border-slate-100 text-slate-500 uppercase text-xs font-semibold">
                    <tr>
                        <th class="px-6 py-4">Kode</th>
                        <th class="px-6 py-4">Event</th>
                        <th class="px-6 py-4">Potongan</th>
                        <th class="px-6 py-4">Min. Belanja</th>
                        <th class="px-6 py-4 text-center">Pemakaian</th>
                        <th class="px-6 py-4">Masa Berlaku</th>
                        <th class="px-6 py-4 text-center">Status</th>
                        <th class="px-6 py-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($vouchers as $v)
                    <tr class="hover:bg-slate-50/80 transition-colors">
                        <td class="px-6 py-4">
                            <span class="font-mono font-bold text-blue-700 bg-blue-50 px-2.5 py-1 rounded-lg border border-blue-100">{{ $v->code }}</span>
                            @if($v->name)
                                <div class="text-xs text-slate-500 mt-1">{{ $v->name }}</div>
                            @endif
                        </td>
                        <td class="px-6 py-4 text-xs font-medium text-slate-700">
                            {{ $v->event ? $v->event->title : 'Semua Event' }}
                        </td>
                        <td class="px-6 py-4 font-semibold text-emerald-700">
                            {{ $v->discountLabel() }}
                        </td>
                        <td class="px-6 py-4 text-xs text-slate-600">
                            {{ (float) $v->min_purchase > 0 ? 'Rp ' . number_format((float) $v->min_purchase, 0, ',', '.') : 'Tidak ada' }}
                        </td>
                        <td class="px-6 py-4 text-center text-xs font-mono">
                            <span class="font-bold text-slate-800">{{ $v->used_count }}</span>
                            <span class="text-slate-400">/ {{ $v->usage_limit ?? '∞' }}</span>
                        </td>
                        <td class="px-6 py-4 text-xs text-slate-500">
                            @if($v->valid_from || $v->valid_until)
                                {{ $v->valid_from ? $v->valid_from->format('d/m/Y') : 'Sekarang' }} - {{ $v->valid_until ? $v->valid_until->format('d/m/Y') : 'Seterusnya' }}
                            @else
                                Selamanya
                            @endif
                        </td>
                        <td class="px-6 py-4 text-center">
                            <form method="POST" action="{{ route('admin.vouchers.toggle', $v->id) }}">
                                @csrf
                                <button type="submit" class="px-3 py-1 rounded-full text-xs font-semibold transition-colors {{ $v->is_active ? 'bg-emerald-100 text-emerald-700 hover:bg-emerald-200' : 'bg-slate-100 text-slate-500 hover:bg-slate-200' }}">
                                    {{ $v->is_active ? 'Aktif' : 'Nonaktif' }}
                                </button>
                            </form>
                        </td>
                        <td class="px-6 py-4 text-center">
                            <div class="flex justify-center gap-2">
                                <button type="button" onclick='openEditVoucherModal(@json($v))'
                                    class="text-blue-600 hover:text-blue-800 bg-blue-50 hover:bg-blue-100 px-3 py-1 rounded-lg text-xs font-medium transition-colors">
                                    Edit
                                </button>
                                <form method="POST" action="{{ route('admin.vouchers.destroy', $v->id) }}" onsubmit="return confirm('Hapus voucher {{ $v->code }}?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-600 hover:text-red-800 bg-red-50 hover:bg-red-100 px-3 py-1 rounded-lg text-xs font-medium transition-colors">
                                        Hapus
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="px-6 py-10 text-center text-slate-400 text-sm">
                            Belum ada voucher. Buat voucher baru di atas.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Modal Edit Voucher --}}
<div id="edit-voucher-modal" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl border border-slate-100 w-full max-w-lg overflow-hidden">
        <div class="p-5 border-b border-slate-100 flex items-center justify-between">
            <h4 class="font-bold text-slate-800 text-base">Edit Voucher</h4>
            <button type="button" onclick="closeEditVoucherModal()" class="text-slate-400 hover:text-slate-600 p-1">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="edit-voucher-form" method="POST" class="p-5 space-y-4">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Kode Voucher *</label>
                    <input type="text" id="edit-v-code" name="code" required oninput="this.value = this.value.toUpperCase().replace(/[^A-Z0-9_-]/g, '')"
                        class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm font-mono uppercase text-slate-800">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Keterangan</label>
                    <input type="text" id="edit-v-name" name="name"
                        class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Event</label>
                    <select id="edit-v-event" name="event_id" class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700">
                        <option value="">Semua Event</option>
                        @foreach($events as $ev)
                            <option value="{{ $ev->id }}">{{ $ev->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Tipe Potongan</label>
                    <select id="edit-discount-type" name="discount_type" onchange="toggleMaxDiscount('edit')"
                        class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700">
                        <option value="fixed">Nominal Potongan (Rp)</option>
                        <option value="percent">Persentase (%)</option>
                        <option value="set_price">Harga Jadi per Tiket (Rp)</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Nilai Potongan *</label>
                    <input type="number" id="edit-v-value" name="discount_value" required min="1" step="any"
                        class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700">
                </div>
                <div id="edit-max-discount-wrap" class="hidden">
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Maks. Potongan</label>
                    <input type="number" id="edit-v-max" name="max_discount" min="0"
                        class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Min. Belanja</label>
                    <input type="number" id="edit-v-min" name="min_purchase" min="0"
                        class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Kuota</label>
                    <input type="number" id="edit-v-limit" name="usage_limit" min="1" placeholder="Tak terbatas"
                        class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Dari Tanggal</label>
                    <input type="date" id="edit-v-from" name="valid_from"
                        class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Sampai Tanggal</label>
                    <input type="date" id="edit-v-until" name="valid_until"
                        class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700">
                </div>
            </div>

            <label class="flex items-center gap-2 cursor-pointer pt-1">
                <input type="checkbox" id="edit-v-active" name="is_active" value="1" class="rounded border-slate-300 text-blue-600">
                <span class="text-sm text-slate-700 font-medium">Voucher Aktif</span>
            </label>

            <div class="pt-3 flex justify-end gap-2">
                <button type="button" onclick="closeEditVoucherModal()" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-4 py-2 rounded-lg text-sm font-medium">Batal</button>
                <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded-lg text-sm font-semibold">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<script>
    function toggleMaxDiscount(prefix) {
        const typeEl = document.getElementById(prefix + '-discount-type');
        const wrapEl = document.getElementById(prefix + '-max-discount-wrap');
        if (!typeEl || !wrapEl) return;
        wrapEl.classList.toggle('hidden', typeEl.value !== 'percent');
    }

    function openEditVoucherModal(v) {
        document.getElementById('edit-voucher-form').action = `{{ url('admin/vouchers') }}/${v.id}`;
        document.getElementById('edit-v-code').value = v.code || '';
        document.getElementById('edit-v-name').value = v.name || '';
        document.getElementById('edit-v-event').value = v.event_id || '';
        document.getElementById('edit-discount-type').value = v.discount_type || 'fixed';
        document.getElementById('edit-v-value').value = v.discount_value || '';
        document.getElementById('edit-v-max').value = v.max_discount || '';
        document.getElementById('edit-v-min').value = v.min_purchase || 0;
        document.getElementById('edit-v-limit').value = v.usage_limit || '';
        document.getElementById('edit-v-from').value = v.valid_from ? String(v.valid_from).slice(0, 10) : '';
        document.getElementById('edit-v-until').value = v.valid_until ? String(v.valid_until).slice(0, 10) : '';
        document.getElementById('edit-v-active').checked = Boolean(v.is_active);
        toggleMaxDiscount('edit');

        const modal = document.getElementById('edit-voucher-modal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function closeEditVoucherModal() {
        const modal = document.getElementById('edit-voucher-modal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
</script>
@endsection
