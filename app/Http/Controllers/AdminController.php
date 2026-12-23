<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf;

class AdminController extends Controller
{
    public function __construct()
    {
        // Constructor bersih tanpa auto-sync agar penghapusan event permanen
    }

    private function checkSuperAdmin()
    {
        if (! auth()->user()->isSuperAdmin()) {
            abort(403, 'Hanya Super Admin yang dapat mengakses halaman ini.');
        }
    }

    public static function parseDateString($dateStr)
    {
        $dateStr = trim($dateStr);
        $dbDate = '2026-09-15'; // Default fallback
        try {
            $months = [
                'Januari' => '01', 'Februari' => '02', 'Maret' => '03', 'April' => '04',
                'Mei' => '05', 'Juni' => '06', 'Juli' => '07', 'Agustus' => '08',
                'September' => '09', 'Oktober' => '10', 'November' => '11', 'Desember' => '12',
                'Jan' => '01', 'Feb' => '02', 'Mar' => '03', 'Apr' => '04',
                'Jun' => '06', 'Jul' => '07', 'Aug' => '08', 'Sep' => '09', 'Oct' => '10', 'Nov' => '11', 'Dec' => '12'
            ];
            // If date is range e.g. "25-26 Juli 2026", extract "26 Juli 2026"
            $cleaned = preg_replace('/^\d+\s*-\s*(\d+)/', '$1', $dateStr);
            foreach ($months as $ind => $num) {
                if (stripos($cleaned, $ind) !== false) {
                    $cleaned = str_ireplace($ind, $num, $cleaned);
                    break;
                }
            }
            $timestamp = strtotime($cleaned);
            if ($timestamp) {
                $dbDate = date('Y-m-d', $timestamp);
            }
        } catch (\Throwable $e) {
            // fallback
        }
        return $dbDate;
    }

    public static function syncEventsToDatabase()
    {
        $events = \App\Http\Controllers\HomeController::loadEvents();
        foreach ($events as $ev) {
            \App\Models\Event::updateOrCreate(
                ['id' => $ev['id']],
                [
                    'title' => $ev['nama'] ?? 'SeTiket',
                    'date' => self::parseDateString($ev['tanggal']),
                    'location' => $ev['lokasi'] ?? 'City Square',
                    'quota' => 5000,
                ]
            );
        }
    }

    /**
     * Jumlah pesanan yang menunggu verifikasi, dibatasi pada event yang
     * ditangani admin tersebut. Super admin melihat seluruh event.
     */
    public static function pendingOrdersCount($user): int
    {
        try {
            if (! $user) {
                return 0;
            }
            $query = \App\Models\Order::where('payment_status', \App\Models\Order::STATUS_WAITING);

            // Pesanan menyimpan event_id sendiri, jadi penyaringannya langsung.
            if (($user->role ?? '') === 'admin' && !empty($user->event_id)) {
                $query->where('event_id', $user->event_id);
            }

            return $query->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public function dashboard(Request $request)
    {
        $user = auth()->user();
        $eventsList = \App\Http\Controllers\HomeController::loadEvents();
        $totalEvents = count($eventsList);

        if ($user && $user->role === 'admin') {
            $selectedEventId = !empty($user->event_id) ? (int) $user->event_id : null;
        } else {
            $rawEventId = $request->query('event_id');
            $selectedEventId = ($rawEventId && $rawEventId !== 'all') ? (int) $rawEventId : null;
        }

        $selectedEvent = null;
        if ($selectedEventId) {
            $selectedEvent = collect($eventsList)->firstWhere('id', $selectedEventId);
            if (!$selectedEvent) {
                try {
                    $dbEv = \App\Models\Event::find($selectedEventId);
                    if ($dbEv) {
                        $selectedEvent = [
                            'id' => $dbEv->id,
                            'nama' => $dbEv->title ?: ('Event #' . $dbEv->id),
                            'lokasi' => $dbEv->location ?: '-',
                            'tanggal' => $dbEv->date ?: '-',
                            'thumbnail' => '',
                            'harga' => 0,
                            'slug' => !empty($dbEv->title) ? \Illuminate\Support\Str::slug($dbEv->title) : ('event-' . $dbEv->id),
                        ];
                    }
                } catch (\Throwable $e) {
                    // Ignore DB lookup error
                }
            } else {
                if (empty($selectedEvent['slug']) && !empty($selectedEvent['nama'])) {
                    $selectedEvent['slug'] = \Illuminate\Support\Str::slug($selectedEvent['nama']);
                }
            }
        }

        $totalParticipants = 0;
        $totalRevenue = 0.0;
        $ticketsSold = 0;
        $checkedIn = 0;
        $pendingOrders = 0;
        $recentEvents = array_slice($eventsList, 0, 4);
        $recentOrders = collect();

        try {
            if ($selectedEventId) {
                $totalParticipants = \App\Models\Participant::where('event_id', $selectedEventId)->count();
                $totalRevenue = (float) (\App\Models\Order::where('event_id', $selectedEventId)
                    ->where('payment_status', \App\Models\Order::STATUS_PAID)->sum('total_amount') ?? 0);
                $ticketsSold = \App\Models\Ticket::whereHas('participant', function($q) use ($selectedEventId) {
                    $q->where('event_id', $selectedEventId);
                })->whereIn('status', ['valid', 'checked-in'])->count();
                $checkedIn = \App\Models\Ticket::whereHas('participant', function($q) use ($selectedEventId) {
                    $q->where('event_id', $selectedEventId);
                })->where('status', 'checked-in')->count();
                $pendingOrders = \App\Models\Order::where('event_id', $selectedEventId)
                    ->where('payment_status', \App\Models\Order::STATUS_WAITING)->count();

                $recentEvents = $selectedEvent ? [$selectedEvent] : [];
                $recentOrders = \App\Models\Order::with(['user', 'event'])
                    ->where('event_id', $selectedEventId)
                    ->latest()->take(5)->get();
            } else {
                $totalParticipants = \App\Models\Participant::count();
                $totalRevenue = (float) (\App\Models\Order::where('payment_status', \App\Models\Order::STATUS_PAID)->sum('total_amount') ?? 0);
                $ticketsSold = \App\Models\Ticket::whereIn('status', ['valid', 'checked-in'])->count();
                $checkedIn = \App\Models\Ticket::where('status', 'checked-in')->count();
                $pendingOrders = \App\Models\Order::where('payment_status', \App\Models\Order::STATUS_WAITING)->count();

                $recentEvents = array_slice($eventsList, 0, 4);
                $recentOrders = \App\Models\Order::with(['user', 'event'])->latest()->take(5)->get();
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Admin dashboard metrics error: ' . $e->getMessage());
        }

        try {
            return view('admin.dashboard', compact(
                'totalParticipants',
                'totalRevenue',
                'ticketsSold',
                'checkedIn',
                'pendingOrders',
                'totalEvents',
                'recentEvents',
                'recentOrders',
                'eventsList',
                'selectedEventId',
                'selectedEvent'
            ));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Admin dashboard view render error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            return response()->view('errors.500', ['exception' => $e], 500);
        }
    }

    public function participants(Request $request)
    {
        $query = \App\Models\Participant::with(['ticket.order', 'user', 'event.admins'])->latest();
        $user = auth()->user();
 
        if ($user->role === 'admin') {
            $query->where('event_id', $user->event_id);
            $categories = \App\Models\EventCategory::where('event_id', $user->event_id)->get();
        } else {
            $categories = \App\Models\EventCategory::select('code', 'name')->groupBy('code', 'name')->get();
        }

        if ($categories->isEmpty()) {
            $categories = collect([
                (object) ['code' => '3K', 'name' => '3K Run'],
                (object) ['code' => '5K', 'name' => '5K Run'],
                (object) ['code' => '10K', 'name' => '10K Run']
            ]);
        }
 
        $currentCategory = $request->category ?? 'all';
        if ($currentCategory !== 'all') {
            $query->where('category', $currentCategory);
        }
 
        if ($request->has('search') && !empty($request->search)) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('fullname', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhereHas('user', function($qu) use ($search) {
                      $qu->where('email', 'like', "%{$search}%");
                  })
                  ->orWhereHas('ticket', function($qt) use ($search) {
                      $qt->where('ticket_code', 'like', "%{$search}%");
                  });
            });
        }
 
        $participants = $query->paginate(10)->withQueryString();
 
        return view('admin.participants', compact('participants', 'currentCategory', 'categories'));
    }
 
    public function editParticipant($id)
    {
        $participant = \App\Models\Participant::findOrFail($id);
        $user = auth()->user();
        if ($user->role === 'admin' && $participant->event_id !== $user->event_id) {
            abort(403, 'Unauthorized action.');
        }
        $categories = \App\Models\EventCategory::where('event_id', $participant->event_id)->get();
        if ($categories->isEmpty()) {
            $categories = collect([
                (object) ['code' => '3K', 'name' => '3K Run'],
                (object) ['code' => '5K', 'name' => '5K Run'],
                (object) ['code' => '10K', 'name' => '10K Run']
            ]);
        }
        $customFields = \App\Models\EventFormField::where('event_id', $participant->event_id)
            ->where('is_core', false)
            ->orderBy('sort_order')
            ->get();

        return view('admin.participant-edit', compact('participant', 'categories', 'customFields'));
    }
 
    public function updateParticipant(Request $request, $id)
    {
        $participant = \App\Models\Participant::with('user')->findOrFail($id);
        $user = auth()->user();
        if ($user->role === 'admin' && $participant->event_id !== $user->event_id) {
            abort(403, 'Unauthorized action.');
        }
 
        $validCategories = \App\Models\EventCategory::where('event_id', $participant->event_id)->pluck('code')->toArray();
        if (empty($validCategories)) {
            $validCategories = ['3K', '5K', '10K'];
        }

        $rules = [
            // Semua opsional — admin event boleh mematikan field mana pun di
            // formulir, jadi peserta bisa memang tidak punya data ini.
            'fullname' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:20',
            'category' => 'nullable|in:' . implode(',', $validCategories),
            'jersey_size' => 'nullable|in:' . implode(',', array_keys(\App\Models\EventFormField::SELECT_OPTIONS['jersey_size'])),
        ];

        if ($participant->user) {
            $rules['email'] = 'nullable|email|max:255|unique:users,email,' . $participant->user->id;
            $rules['password'] = 'nullable|string|min:6';
        }

        $request->validate($rules);
 
        $participant->update($request->only('fullname', 'phone', 'category', 'jersey_size'));

        if ($participant->user) {
            if ($request->filled('email')) {
                $participant->user->email = strtolower(trim($request->email));
            }
            if ($request->filled('password')) {
                $participant->user->password = \Illuminate\Support\Facades\Hash::make($request->password);
                $participant->user->plain_password = $request->password;
            }
            $participant->user->save();
        }
 
        return redirect()->route('admin.participants')->with('success', 'Participant data updated successfully!');
    }

    public function updateParticipantAccount(Request $request, $id)
    {
        $participant = \App\Models\Participant::with('user')->findOrFail($id);
        $user = auth()->user();
        if ($user->role === 'admin' && $participant->event_id !== $user->event_id) {
            abort(403, 'Unauthorized action.');
        }

        $accountUser = $participant->user;
        if (!$accountUser) {
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Peserta ini belum terhubung dengan akun user.'
                ], 422);
            }
            return redirect()->back()->with('error', 'Peserta ini belum terhubung dengan akun user.');
        }

        $request->validate([
            'email' => 'required|email|max:255|unique:users,email,' . $accountUser->id,
            'password' => 'nullable|string|min:6',
        ]);

        $accountUser->email = strtolower(trim($request->email));

        if ($request->filled('password')) {
            $accountUser->password = \Illuminate\Support\Facades\Hash::make($request->password);
            $accountUser->plain_password = $request->password;
        }

        $accountUser->save();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Akun dan password peserta berhasil disimpan!',
                'email' => $accountUser->email,
                'plain_password' => $accountUser->plain_password,
            ]);
        }

        return redirect()->back()->with('success', 'Akun dan password peserta berhasil diperbarui!');
    }

    public function deleteParticipant($id)
    {
        $participant = \App\Models\Participant::findOrFail($id);
        $user = auth()->user();
        if ($user->role === 'admin' && $participant->event_id !== $user->event_id) {
            abort(403, 'Unauthorized action.');
        }
        
        // Manual cascade delete
        if ($participant->ticket) {
            $participant->ticket()->delete();
        }
        $participant->delete();

        return redirect()->back()->with('success', 'Participant deleted successfully!');
    }

    public function bulkDestroyParticipant(Request $request)
    {
        $ids = $request->input('ids', []);
        if (!is_array($ids) || empty($ids)) {
            return redirect()->back()->with('error', 'Select participants to delete first.');
        }

        $user = auth()->user();
        foreach ($ids as $id) {
            $participant = \App\Models\Participant::find($id);
            if ($participant) {
                if ($user->role === 'admin' && $participant->event_id !== $user->event_id) {
                    continue; // Skip unauthorized deletion
                }
                if ($participant->ticket) {
                    $participant->ticket()->delete();
                }
                $participant->delete();
            }
        }

        return redirect()->back()->with('success', 'Selected participants deleted successfully!');
    }

    /**
     * Format biodata lengkap peserta dari tiket untuk ditampilkan di QR Scanner.
     */
    private function formatTicketBiodata(\App\Models\Ticket $ticket, ?\Illuminate\Support\Collection $customFields = null): array
    {
        $participant = $ticket->participant;
        if (! $participant) {
            return [
                'fullname' => 'Peserta',
                'ticket_code' => $ticket->ticket_code,
                'category' => $ticket->ticket_category ?? 'Tiket Masuk',
                'bib_number' => $ticket->bib_number,
                'event' => 'SeTiket Event',
                'custom_fields' => [],
            ];
        }

        if ($customFields === null) {
            $customFields = \App\Models\EventFormField::where('event_id', $participant->event_id)
                ->where('is_core', false)
                ->orderBy('sort_order')
                ->get();
        }

        $genderLabel = match ($participant->gender) {
            'male' => 'Laki-laki',
            'female' => 'Perempuan',
            default => $participant->gender,
        };

        $dobFormatted = null;
        if (! empty($participant->dob)) {
            try {
                $dobFormatted = \Carbon\Carbon::parse($participant->dob)->format('d/m/Y');
            } catch (\Throwable $e) {
                $dobFormatted = $participant->dob;
            }
        }

        $customAnswers = [];
        foreach ($customFields as $field) {
            $ans = $participant->customAnswer($field);
            if ($ans !== '' && $ans !== '-') {
                $customAnswers[] = [
                    'label' => $field->label,
                    'type' => $field->type,
                    'value' => $field->type === \App\Models\EventFormField::TYPE_FILE
                        ? url('/storage/' . ltrim($ans, '/'))
                        : $ans,
                ];
            }
        }

        return [
            'fullname' => $participant->displayName(),
            'ticket_code' => $ticket->ticket_code,
            'event' => $participant->event->title ?? 'SeTiket Event',
            'category' => $participant->category ?? ($ticket->ticket_category ?? 'Tiket Masuk'),
            'bib_number' => $participant->bib_number ?: $ticket->bib_number,
            'jersey_size' => $participant->jersey_size,
            'phone' => $participant->phone,
            'email' => $participant->user->email ?? null,
            'nik' => $participant->nik,
            'gender' => $genderLabel,
            'dob' => $dobFormatted,
            'city' => $participant->city,
            'address' => $participant->address,
            'emergency_contact' => $participant->emergency_contact,
            'medical_history' => $participant->medical_history,
            'custom_fields' => $customAnswers,
            'checked_in_at' => $ticket->updated_at ? $ticket->updated_at->format('d/m/Y H:i') : now()->format('d/m/Y H:i'),
        ];
    }

    public function scanner()
    {
        $user = auth()->user();
        $query = \App\Models\Ticket::with(['participant.event', 'participant.user'])
            ->where('status', 'checked-in')
            ->latest('updated_at');

        if ($user && $user->role === 'admin' && $user->event_id) {
            $query->whereHas('participant', function ($q) use ($user) {
                $q->where('event_id', $user->event_id);
            });
        }

        $recentCheckins = $query->take(25)->get();

        $eventIds = $recentCheckins->pluck('participant.event_id')->filter()->unique();
        $customFieldsByEvent = \App\Models\EventFormField::whereIn('event_id', $eventIds)
            ->where('is_core', false)
            ->orderBy('sort_order')
            ->get()
            ->groupBy('event_id');

        $recentBiodata = [];
        foreach ($recentCheckins as $recent) {
            $evId = $recent->participant?->event_id;
            $fields = $evId ? ($customFieldsByEvent->get($evId) ?? collect()) : collect();
            $recentBiodata[$recent->id] = $this->formatTicketBiodata($recent, $fields);
        }

        return view('admin.scanner', compact('recentCheckins', 'recentBiodata'));
    }

    public function scanTicket(Request $request)
    {
        $code = trim($request->input("qr_code", ""));

        if (empty($code)) {
            return response()->json(["success" => false, "message" => "Kode tiket atau QR code tidak boleh kosong."]);
        }

        // Cek jika qr_code berupa URL (misal: https://setiket.id/ticket/ST-1-5K-NR-0001)
        if (preg_match("/ticket\/([A-Za-z0-9_\-]+)/i", $code, $matches)) {
            $code = $matches[1];
        }

        // Cek berdasarkan qr_code, ticket_code langsung, atau uppercase
        $ticket = \App\Models\Ticket::with(["participant.event", "participant.user"])
            ->where("qr_code", $code)
            ->orWhere("ticket_code", $code)
            ->orWhere("ticket_code", strtoupper($code))
            ->first();

        if (!$ticket) {
            return response()->json(["success" => false, "message" => "Tiket dengan kode \"" . $code . "\" tidak ditemukan!"]);
        }

        $user = auth()->user();
        if ($user->role === "admin" && $ticket->participant && $ticket->participant->event_id !== $user->event_id) {
            return response()->json(["success" => false, "message" => "Tiket ini terdaftar pada event lain dan di luar wewenang Anda!"]);
        }

        if ($ticket->status === "checked-in") {
            $updatedAt = $ticket->updated_at ? $ticket->updated_at->format("d/m/Y H:i") : "sebelumnya";
            return response()->json([
                "success" => false,
                "message" => "Tiket sudah pernah check-in (" . $updatedAt . ")! Tidak dapat digunakan ulang.",
                "ticket_id" => $ticket->id,
                "participant" => $ticket->participant ? $ticket->participant->displayName() : "Peserta",
                "ticket_code" => $ticket->ticket_code,
                "biodata" => $this->formatTicketBiodata($ticket),
            ]);
        }

        if ($ticket->status !== "valid") {
            return response()->json([
                "success" => false,
                "message" => "Tiket belum valid atau pembayaran belum diverifikasi (status: " . $ticket->status . ")."
            ]);
        }

        $ticket->update(["status" => "checked-in"]);
        $ticket->refresh();

        $categoryName = $ticket->participant->category ?? ($ticket->ticket_category ?? "Tiket Masuk");
        $bib = (!empty($ticket->participant->bib_number)) ? " | BIB: " . $ticket->participant->bib_number : ((!empty($ticket->bib_number)) ? " | BIB: " . $ticket->bib_number : "");
        $eventTitle = $ticket->participant->event->title ?? "SeTiket Event";

        return response()->json([
            "success" => true,
            "message" => "Check-in berhasil! Selamat datang.",
            "ticket_id" => $ticket->id,
            "participant" => $ticket->participant ? $ticket->participant->displayName() : "Peserta",
            "ticket_code" => $ticket->ticket_code,
            "category" => $categoryName . $bib,
            "event" => $eventTitle,
            "checked_in_at" => now()->format('H:i'),
            "biodata" => $this->formatTicketBiodata($ticket),
        ]);
    }

    /**
     * Batalkan / hapus status scan check-in satu tiket agar kembali valid.
     */
    public function deleteScan(Request $request, $id)
    {
        $ticket = \App\Models\Ticket::with('participant')->findOrFail($id);
        $user = auth()->user();

        if ($user->role === 'admin' && $ticket->participant && $ticket->participant->event_id !== $user->event_id) {
            abort(403, 'Tiket ini milik event lain.');
        }

        $ticket->update(['status' => 'valid']);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Data scan tiket ' . $ticket->ticket_code . ' berhasil dihapus. Tiket kembali berstatus Valid.',
            ]);
        }

        return redirect()->back()->with('success', 'Data scan tiket ' . $ticket->ticket_code . ' berhasil dihapus.');
    }

    /**
     * Hapus semua riwayat scan check-in (kembalikan ke status valid).
     */
    public function clearScans(Request $request)
    {
        $user = auth()->user();
        $query = \App\Models\Ticket::where('status', 'checked-in');

        if ($user->role === 'admin' && $user->event_id) {
            $query->whereHas('participant', function ($q) use ($user) {
                $q->where('event_id', $user->event_id);
            });
        }

        $count = $query->update(['status' => 'valid']);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $count . ' riwayat scan berhasil dihapus. Semua tiket kembali berstatus Valid.',
            ]);
        }

        return redirect()->back()->with('success', $count . ' riwayat scan berhasil dihapus.');
    }

    public function exportCSV(Request $request)
    {
        $query = \App\Models\Participant::with(['user', 'ticket.order'])->latest();
        $user = auth()->user();

        if ($user->role === 'admin') {
            $query->where('event_id', $user->event_id);
        }

        if ($request->has('category') && $request->category !== 'all') {
            $query->where('category', $request->category);
        }

        if ($request->has('search') && !empty($request->search)) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('fullname', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhereHas('user', function($qu) use ($search) {
                      $qu->where('email', 'like', "%{$search}%");
                  })
                  ->orWhereHas('ticket', function($qt) use ($search) {
                      $qt->where('ticket_code', 'like', "%{$search}%");
                  });
            });
        }

        $participants = $query->get();
        
        $filename = "participants_setiket.csv";
        
        $headers = [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        // Kolom tambahan diambil dari field custom milik event yang muncul di
        // hasil export. Untuk admin yang terikat satu event, ini persis daftar
        // pertanyaan tambahan event itu.
        $customFields = \App\Models\EventFormField::whereIn('event_id', $participants->pluck('event_id')->unique())
            ->where('is_core', false)
            ->orderBy('event_id')
            ->orderBy('sort_order')
            ->get();

        $callback = function() use ($participants, $customFields) {
            $file = fopen('php://output', 'w');

            // Add UTF-8 BOM for Excel compatibility
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));

            // Write column headers
            $header = ['ID', 'Nama Lengkap', 'NIK', 'Asal Kota', 'Email', 'No. WhatsApp', 'Kategori', 'Ukuran Jersey', 'Riwayat Penyakit', 'Kode Pesanan', 'Kode Tiket', 'Status Pembayaran', 'Status Check-in'];
            foreach ($customFields as $field) {
                $header[] = $field->label;
            }
            fputcsv($file, $header, ';');

            foreach ($participants as $p) {
                $paymentStatus = 'Pending';
                if ($p->ticket && $p->ticket->order) {
                    $paymentStatus = $p->ticket->order->payment_status;
                }

                $row = [
                    $p->id,
                    $p->displayName(),
                    $p->nik ?? '-',
                    $p->city ?? '-',
                    $p->user->email ?? '-',
                    $p->phone,
                    $p->category,
                    $p->jersey_size,
                    $p->medical_history ?? '-',
                    $p->ticket->order->order_code ?? '-',
                    $p->ticket->ticket_code ?? '-',
                    strtoupper($paymentStatus),
                    strtoupper($p->ticket->status ?? 'pending')
                ];

                foreach ($customFields as $field) {
                    // Peserta dari event lain tidak punya field ini — biarkan kosong.
                    $row[] = $field->event_id === $p->event_id ? $p->customAnswer($field) : '';
                }

                fputcsv($file, $row, ';');
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Antrian verifikasi: satu baris per pesanan, bukan per tiket.
     */
    public function orders(Request $request)
    {
        $query = \App\Models\Order::with(['event', 'user', 'tickets.participant'])
            ->withCount('tickets')
            ->latest();
        $user = auth()->user();

        if ($user->role === 'admin') {
            $query->where('event_id', $user->event_id);
        }

        $currentStatus = $request->status ?? 'all';
        if ($currentStatus !== 'all') {
            $query->where('payment_status', $currentStatus);
        }

        if ($request->has('search') && !empty($request->search)) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('order_code', 'like', "%{$search}%")
                  ->orWhere('payment_method', 'like', "%{$search}%")
                  ->orWhere('payment_status', 'like', "%{$search}%")
                  ->orWhere('total_amount', 'like', "%{$search}%")
                  ->orWhereHas('user', function($qu) use ($search) {
                      $qu->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                  })
                  ->orWhereHas('tickets', function($qt) use ($search) {
                      $qt->where('ticket_code', 'like', "%{$search}%")
                        ->orWhereHas('participant', function($qp) use ($search) {
                            $qp->where('fullname', 'like', "%{$search}%")
                              ->orWhere('phone', 'like', "%{$search}%")
                              ->orWhere('nik', 'like', "%{$search}%");
                        });
                  });
            });
        }

        $orders = $query->paginate(10)->withQueryString();

        return view('admin.orders', compact('orders', 'currentStatus'));
    }

    public function bulkDestroyOrder(Request $request)
    {
        $ids = $request->input('ids', []);
        if (!is_array($ids) || empty($ids)) {
            return redirect()->back()->with('error', 'Pilih pesanan yang ingin dihapus terlebih dahulu.');
        }

        $user = auth()->user();
        foreach ($ids as $id) {
            $order = \App\Models\Order::with('tickets.participant')->find($id);
            if (! $order) {
                continue;
            }
            if ($user->role === 'admin' && $order->event_id !== $user->event_id) {
                continue; // Lewati pesanan milik event lain
            }

            // Peserta ikut dihapus supaya NIK-nya bebas dipakai mendaftar lagi.
            foreach ($order->tickets as $ticket) {
                $ticket->participant?->delete();
                $ticket->delete();
            }

            if ($order->proof_of_payment) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($order->proof_of_payment);
            }

            $order->delete();
        }

        return redirect()->back()->with('success', 'Pesanan terpilih berhasil dihapus!');
    }

    /**
     * Hapus permanen seluruh data pesanan, tiket, dan peserta (Super Admin only).
     */
    public function wipeAllOrders(Request $request)
    {
        $this->checkSuperAdmin();

        try {
            \Illuminate\Support\Facades\DB::statement('SET FOREIGN_KEY_CHECKS=0;');
            \App\Models\Ticket::truncate();
            \App\Models\Participant::truncate();
            \App\Models\Order::truncate();
            \Illuminate\Support\Facades\DB::statement('SET FOREIGN_KEY_CHECKS=1;');

            // Bersihkan file bukti pembayaran dari storage public/proofs
            try {
                $files = \Illuminate\Support\Facades\Storage::disk('public')->files('proofs');
                if (!empty($files)) {
                    \Illuminate\Support\Facades\Storage::disk('public')->delete($files);
                }
            } catch (\Throwable $e) {
                // ignore
            }

            return redirect()->route('admin.orders')->with('success', 'Seluruh data pesanan, tiket, dan peserta berhasil dibersihkan.');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Wipe orders error: ' . $e->getMessage());
            return redirect()->route('admin.orders')->with('error', 'Gagal membersihkan data: ' . $e->getMessage());
        }
    }

    /**
     * Setujui satu pesanan: seluruh tiket di dalamnya langsung terbit.
     *
     * Pembeli hanya melakukan satu kali transfer, jadi admin cukup memverifikasi
     * satu kali walaupun pesanannya berisi banyak tiket.
     */
    public function approveOrder($id)
    {
        $order = \App\Models\Order::with('tickets.participant')->findOrFail($id);
        $user = auth()->user();
        if ($user->role === 'admin' && $order->event_id !== $user->event_id) {
            abort(403, 'Unauthorized action.');
        }

        $order->update([
            'payment_status' => \App\Models\Order::STATUS_PAID,
            'rejection_reason' => null,
            'verified_by' => $user->id,
            'verified_at' => now(),
        ]);

        foreach ($order->tickets as $ticket) {
            $ticket->update([
                'status' => 'valid',
                'qr_code' => 'QR-' . $ticket->ticket_code . '-' . uniqid(),
            ]);

            $this->notifyParticipant($ticket);
        }

        $jumlah = $order->tickets->count();

        return redirect()->back()->with('success', "Pesanan {$order->order_code} disetujui! {$jumlah} tiket diterbitkan dan notifikasi WA dikirim.");
    }

    /**
     * Tolak pesanan — pembeli bisa mengunggah ulang bukti transfernya.
     */
    public function rejectOrder(Request $request, $id)
    {
        $order = \App\Models\Order::findOrFail($id);
        $user = auth()->user();
        if ($user->role === 'admin' && $order->event_id !== $user->event_id) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate([
            'rejection_reason' => 'required|string|max:500',
        ], [
            'rejection_reason.required' => 'Alasan penolakan wajib diisi agar pembeli tahu apa yang harus diperbaiki.',
        ]);

        $order->update([
            'payment_status' => \App\Models\Order::STATUS_REJECTED,
            'rejection_reason' => $request->rejection_reason,
            'verified_by' => $user->id,
            'verified_at' => now(),
        ]);

        // Tiket dikembalikan ke status menunggu.
        $order->tickets()->update(['status' => 'pending', 'qr_code' => null]);

        // Kirim notifikasi email alasan penolakan ke pembeli
        $buyerEmail = $order->user?->email;
        if ($buyerEmail) {
            try {
                \Illuminate\Support\Facades\Mail::to($buyerEmail)
                    ->send(new \App\Mail\OrderRejectedMail($order, $request->rejection_reason));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Mail Error (OrderRejectedMail to ' . $buyerEmail . '): ' . $e->getMessage());
            }
        }

        return redirect()->back()->with('success', "Pesanan {$order->order_code} ditolak. Pembeli dapat mengunggah ulang bukti pembayaran.");
    }

    /**
     * Kirim detail e-ticket ke WhatsApp peserta lewat Fonnte, kalau dikonfigurasi.
     */
    private function notifyParticipant(\App\Models\Ticket $ticket): void
    {
        $participant = $ticket->participant;
        if (! $participant) {
            return;
        }

        $pdfUrl = route('ticket.pdf', $ticket->ticket_code);

        $categoryModel = \App\Models\EventCategory::where('event_id', $participant->event_id)
            ->where('code', $participant->category)
            ->first();
        $ticketTitle = $categoryModel ? $categoryModel->name : $participant->category;

        $waMessage = "*PEMBAYARAN BERHASIL*\n" .
                     "*SeTiket*\n\n" .
                     "Halo *{$participant->displayName()}*,\n\n" .
                     "Pembayaran pendaftaran Anda untuk event *SeTiket* telah berhasil diverifikasi!\n\n" .
                     "*Detail Peserta:*\n" .
                     "• Nama Lengkap: *{$participant->displayName()}*\n" .
                     "• No. WhatsApp: *{$participant->phone}*\n" .
                     "• Kode Tiket: *{$ticket->ticket_code}*\n" .
                     "• Kategori: *{$ticketTitle}*\n" .
                     "• Ukuran Jersey: *{$participant->jersey_size}*\n\n" .
                     "*Download PDF Resmi E-Ticket:*\n{$pdfUrl}\n\n" .
                     "*Catatan:*\n" .
                     "Silakan simpan link di atas atau unduh PDF tiket Anda. Tunjukkan QR Code pada tiket saat melakukan check-in di lokasi acara untuk pengambilan Race Pack & BIB.\n\n" .
                     "Terima kasih atas partisipasi Anda, sampai jumpa di garis start!";

        // Attempt to send via Fonnte WA API (if configured in .env)
        $fonnteToken = env('FONNTE_TOKEN');
        if ($fonnteToken) {
            try {
                \Illuminate\Support\Facades\Http::withHeaders([
                    'Authorization' => $fonnteToken,
                ])->post('https://api.fonnte.com/send', [
                    'target' => $participant->phone,
                    'message' => $waMessage,
                ]);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('WA API Error: ' . $e->getMessage());
            }
        } else {
            // Log the message if API is not configured
            \Illuminate\Support\Facades\Log::info("WA Message to {$participant->phone}: \n" . $waMessage);
        }

        // Kirim E-Ticket via Email resmi SeTiket
        $recipientEmail = $participant->email ?? $participant->user?->email;
        if ($recipientEmail) {
            try {
                \Illuminate\Support\Facades\Mail::to($recipientEmail)
                    ->send(new \App\Mail\TicketApproved($ticket));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Mail Error (TicketApproved to ' . $recipientEmail . '): ' . $e->getMessage());
            }
        }
    }

    // ===== E-TICKET PDF =====

    public function downloadEticket($ticket_code)
    {
        $ticket = \App\Models\Ticket::with(['participant.event'])
            ->where('ticket_code', $ticket_code)
            ->firstOrFail();

        $user = auth()->user();
        if ($user->role === 'admin' && $ticket->participant->event_id !== $user->event_id) {
            abort(403, 'Unauthorized action.');
        }

        // Fetch QR code as base64 so DomPDF can embed it without external HTTP requests
        $qrBase64 = null;
        if ($ticket->qr_code) {
            $qrData = urlencode($ticket->qr_code);
            $qrUrl  = "https://api.qrserver.com/v1/create-qr-code/?size=300x300&data={$qrData}";
            
            // 1. Try Laravel Http Client
            try {
                $response = \Illuminate\Support\Facades\Http::withOptions([
                    'verify' => false,
                ])->timeout(5)->get($qrUrl);

                if ($response->successful()) {
                    $qrBase64 = 'data:image/png;base64,' . base64_encode($response->body());
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('QR fetch via Http client failed, trying fallback: ' . $e->getMessage());
            }

            // 2. Fallback to file_get_contents
            if (empty($qrBase64)) {
                try {
                    $context = stream_context_create([
                        'http' => [
                            'timeout'     => 5,
                            'user_agent'  => 'Mozilla/5.0',
                        ],
                        'ssl' => [
                            'verify_peer'       => false,
                            'verify_peer_name'  => false,
                        ],
                    ]);
                    $imageData = @file_get_contents($qrUrl, false, $context);
                    if ($imageData !== false) {
                        $qrBase64 = 'data:image/png;base64,' . base64_encode($imageData);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('QR fetch via file_get_contents failed: ' . $e->getMessage());
                }
            }
        }

        $pdf = Pdf::loadView('admin.eticket-pdf', compact('ticket', 'qrBase64'))
            ->setPaper('a4', 'portrait');

        return $pdf->download('eticket-' . $ticket->ticket_code . '.pdf');
    }

    // ===== EVENT MANAGEMENT =====

    public function events(Request $request)
    {
        $this->checkSuperAdmin();
        $events = \App\Http\Controllers\HomeController::loadEvents();

        // 1. Search
        $search = $request->input('search');
        if (!empty($search)) {
            $events = array_filter($events, function($ev) use ($search) {
                return (isset($ev['nama']) && stripos($ev['nama'], $search) !== false) ||
                       (isset($ev['lokasi']) && stripos($ev['lokasi'], $search) !== false) ||
                       (isset($ev['tanggal']) && stripos($ev['tanggal'], $search) !== false);
            });
            // Re-index array keys
            $events = array_values($events);
        }

        // 2. Pagination
        $perPage = 10;
        $page = $request->query('page', 1);
        $offset = ($page - 1) * $perPage;
        
        $paginatedItems = array_slice($events, $offset, $perPage);
        $events = new \Illuminate\Pagination\LengthAwarePaginator(
            $paginatedItems,
            count($events),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('admin.events', compact('events'));
    }

    public static function storeThumbnailFile(\Illuminate\Http\UploadedFile $file): string
    {
        $extension = $file->getClientOriginalExtension() ?: 'png';
        $filename = time() . '_' . \Illuminate\Support\Str::random(10) . '.' . $extension;

        // 1. Simpan ke Storage disk public (kompatibel penuh dengan Storage::fake dan unit test)
        \Illuminate\Support\Facades\Storage::disk('public')->putFileAs('thumbnails', $file, $filename);

        // 2. Jika bukan unit test, salin juga ke public/images/thumbnails dan public/storage/thumbnails
        if (!app()->runningUnitTests()) {
            $destImages = public_path('images/thumbnails');
            if (!file_exists($destImages)) {
                @mkdir($destImages, 0755, true);
            }
            @copy(storage_path('app/public/thumbnails/' . $filename), $destImages . '/' . $filename);

            $destPublicStorage = public_path('storage/thumbnails');
            if (!file_exists($destPublicStorage)) {
                @mkdir($destPublicStorage, 0755, true);
            }
            @copy(storage_path('app/public/thumbnails/' . $filename), $destPublicStorage . '/' . $filename);
        }

        return '/storage/thumbnails/' . $filename;
    }

    public function storeEvent(Request $request)
    {
        $this->checkSuperAdmin();
        $request->validate([
            'nama'             => 'required|string|max:255',
            'lokasi'           => 'required|string|max:255',
            'tanggal'          => 'required|string|max:100',
            'harga'            => 'required|integer|min:0',
            'kategori'         => 'required|in:upcoming,highlight,ended',
            'urlBeli'          => 'nullable|string|max:500',
            'thumbnail'        => 'nullable|image|mimes:jpeg,png,webp|max:1024',
            'waktu'            => 'nullable|string|max:100',
            'deskripsi'        => 'nullable|string|max:5000',
            'syarat_ketentuan' => 'nullable|string|max:5000',
        ]);

        $events = \App\Http\Controllers\HomeController::loadEvents();
        $maxId  = count($events) > 0 ? max(array_column($events, 'id')) : 0;

        $thumbnailPath = '';
        if ($request->hasFile('thumbnail')) {
            $thumbnailPath = self::storeThumbnailFile($request->file('thumbnail'));
        }

        $newEventId = $maxId + 1;
        $slug = \Illuminate\Support\Str::slug($request->nama);
        $existingSlugs = array_filter(array_column($events, 'slug'));
        if (in_array($slug, $existingSlugs)) {
            $slug .= '-' . $newEventId;
        }

        $events[] = [
            'id'               => $newEventId,
            'slug'             => $slug,
            'nama'             => $request->nama,
            'lokasi'           => $request->lokasi,
            'tanggal'          => $request->tanggal,
            'harga'            => (int) $request->harga,
            'thumbnail'        => $thumbnailPath,
            'kategori'         => $request->kategori,
            'urlBeli'          => $request->urlBeli ?: 'https://wa.me/6289681201941',
            'waktu'            => $request->waktu ?? '',
            'deskripsi'        => $request->deskripsi ?? '',
            'syarat_ketentuan' => $request->syarat_ketentuan ?? '',
        ];

        \App\Http\Controllers\HomeController::saveEvents($events);
        
        // Database sync
        \App\Models\Event::updateOrCreate(
            ['id' => $newEventId],
            [
                'title' => $request->nama,
                'date' => self::parseDateString($request->tanggal),
                'location' => $request->lokasi,
                'quota' => 5000,
            ]
        );

        return redirect()->route('admin.payment-accounts', ['event_id' => $newEventId])
            ->with('success', 'Event berhasil ditambahkan! Tambahkan rekening tujuan transfer agar peserta bisa membeli tiket.');
    }

    public function updateEvent(Request $request, $id)
    {
        $this->checkSuperAdmin();
        $request->validate([
            'nama'             => 'required|string|max:255',
            'lokasi'           => 'required|string|max:255',
            'tanggal'          => 'required|string|max:100',
            'harga'            => 'required|integer|min:0',
            'kategori'         => 'required|in:upcoming,highlight,ended',
            'urlBeli'          => 'nullable|string|max:500',
            'thumbnail'        => 'nullable|image|mimes:jpeg,png,webp|max:1024',
            'waktu'            => 'nullable|string|max:100',
            'deskripsi'        => 'nullable|string|max:5000',
            'syarat_ketentuan' => 'nullable|string|max:5000',
        ]);

        $events = \App\Http\Controllers\HomeController::loadEvents();
        $found = false;

        $newSlug = \Illuminate\Support\Str::slug($request->nama);
        foreach ($events as $other) {
            if ($other['id'] != $id && ($other['slug'] ?? '') === $newSlug) {
                $newSlug .= '-' . $id;
                break;
            }
        }

        foreach ($events as &$ev) {
            if ($ev['id'] == $id) {
                $ev['nama']             = $request->nama;
                $ev['slug']             = $newSlug;
                $ev['lokasi']           = $request->lokasi;
                $ev['tanggal']          = $request->tanggal;
                $ev['harga']            = (int) $request->harga;
                $ev['kategori']         = $request->kategori;
                $ev['urlBeli']          = $request->urlBeli ?: 'https://wa.me/6289681201941';
                $ev['waktu']            = $request->waktu ?? '';
                $ev['deskripsi']        = $request->deskripsi ?? '';
                $ev['syarat_ketentuan'] = $request->syarat_ketentuan ?? '';
                
                if ($request->hasFile('thumbnail')) {
                    $ev['thumbnail'] = self::storeThumbnailFile($request->file('thumbnail'));
                }
                $found = true;
                break;
            }
        }
        unset($ev);

        if ($found) {
            \App\Http\Controllers\HomeController::saveEvents($events);
            
            // Database sync
            \App\Models\Event::updateOrCreate(
                ['id' => $id],
                [
                    'title' => $request->nama,
                    'date' => self::parseDateString($request->tanggal),
                    'location' => $request->lokasi,
                    'quota' => 5000,
                ]
            );
        }

        return redirect()->route('admin.events')->with('success', 'Event berhasil diperbarui!');
    }

    public function destroyEvent($id)
    {
        $this->checkSuperAdmin();
        $id = (int) $id;

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($id) {
                // 1. Lepas asosiasi admin event jika ada
                \App\Models\User::where('event_id', $id)->update(['event_id' => null]);

                // 2. Hapus tiket yang berhubungan dengan order atau participant event ini
                $orderIds = \App\Models\Order::where('event_id', $id)->pluck('id');
                \App\Models\Ticket::whereIn('order_id', $orderIds)->delete();

                $participantIds = \App\Models\Participant::where('event_id', $id)->pluck('id');
                \App\Models\Ticket::whereIn('participant_id', $participantIds)->delete();

                // 3. Hapus participant event ini
                \App\Models\Participant::where('event_id', $id)->delete();

                // 4. Hapus order event ini
                \App\Models\Order::where('event_id', $id)->delete();

                // 5. Hapus konfigurasi tiket, rekening pembayaran, dan form field
                \App\Models\EventCategory::where('event_id', $id)->delete();
                \App\Models\EventPaymentAccount::where('event_id', $id)->delete();
                \App\Models\EventFormField::where('event_id', $id)->delete();

                // 6. Hapus event dari database
                $dbEvent = \App\Models\Event::find($id);
                if ($dbEvent) {
                    $dbEvent->delete();
                }
            });

            // 7. Hapus dari events.json
            $events = \App\Http\Controllers\HomeController::loadEvents();
            $thumbnailToDelete = '';
            foreach ($events as $ev) {
                if ($ev['id'] == $id && !empty($ev['thumbnail'])) {
                    $thumbnailToDelete = $ev['thumbnail'];
                    break;
                }
            }
            $events = array_values(array_filter($events, fn($e) => $e['id'] != $id));
            \App\Http\Controllers\HomeController::saveEvents($events);

            if ($thumbnailToDelete) {
                $this->deleteThumbnailFile($thumbnailToDelete);
            }

            return redirect()->route('admin.events')->with('success', 'Event berhasil dihapus beserta seluruh data terkait!');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Gagal menghapus event ID {$id}: " . $e->getMessage());
            return redirect()->route('admin.events')->with('error', 'Gagal menghapus event: ' . $e->getMessage());
        }
    }

    public function bulkDestroyEvent(Request $request)
    {
        $this->checkSuperAdmin();
        $ids = array_map('intval', $request->input('ids', []));
        if (empty($ids)) {
            return redirect()->back()->with('error', 'Pilih event yang ingin dihapus terlebih dahulu.');
        }

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($ids) {
                \App\Models\User::whereIn('event_id', $ids)->update(['event_id' => null]);

                $orderIds = \App\Models\Order::whereIn('event_id', $ids)->pluck('id');
                \App\Models\Ticket::whereIn('order_id', $orderIds)->delete();

                $participantIds = \App\Models\Participant::whereIn('event_id', $ids)->pluck('id');
                \App\Models\Ticket::whereIn('participant_id', $participantIds)->delete();

                \App\Models\Participant::whereIn('event_id', $ids)->delete();
                \App\Models\Order::whereIn('event_id', $ids)->delete();
                \App\Models\EventCategory::whereIn('event_id', $ids)->delete();
                \App\Models\EventPaymentAccount::whereIn('event_id', $ids)->delete();
                \App\Models\EventFormField::whereIn('event_id', $ids)->delete();

                \App\Models\Event::whereIn('id', $ids)->delete();
            });

            $events = \App\Http\Controllers\HomeController::loadEvents();
            $events = array_values(array_filter($events, fn($e) => !in_array((int)$e['id'], $ids)));
            \App\Http\Controllers\HomeController::saveEvents($events);

            return redirect()->route('admin.events')->with('success', count($ids) . ' event terpilih berhasil dihapus!');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Gagal menghapus massal event: " . $e->getMessage());
            return redirect()->route('admin.events')->with('error', 'Gagal menghapus event terpilih: ' . $e->getMessage());
        }
    }

    // ===== GAMBAR / THUMBNAIL EVENT =====

    /**
     * Halaman pengaturan gambar event.
     *
     * Beda dengan Manajemen Event yang dikunci super admin: gambar adalah materi
     * promosi yang dipegang penyelenggara, jadi admin event boleh mengurus
     * gambar event yang dia tangani sendiri tanpa menunggu super admin.
     */
    public function eventImage(Request $request)
    {
        $event = $this->resolveFormEvent($request);
        $thumbnail = $this->eventThumbnail($event->id);

        $events = auth()->user()->isSuperAdmin()
            ? \App\Models\Event::orderBy('id')->get()
            : collect([$event]);

        return view('admin.event-image', compact('event', 'thumbnail', 'events'));
    }

    public function updateEventImage(Request $request)
    {
        $event = $this->resolveFormEvent($request);

        $request->validate([
            'thumbnail' => 'required|image|mimes:jpeg,png,webp|max:1024',
        ], [
            'thumbnail.required' => 'Pilih dulu gambar yang mau diunggah.',
            'thumbnail.image' => 'Berkas yang diunggah harus berupa gambar.',
            'thumbnail.mimes' => 'Format gambar harus JPG, PNG, atau WebP.',
            'thumbnail.max' => 'Ukuran gambar maksimal 1 MB.',
        ]);

        $lama = $this->eventThumbnail($event->id);
        $path = self::storeThumbnailFile($request->file('thumbnail'));

        $this->saveEventThumbnail($event->id, $path);
        $this->deleteThumbnailFile($lama);

        return redirect()->route('admin.event-image', ['event_id' => $event->id])
            ->with('success', 'Gambar event berhasil diperbarui. Peserta langsung melihat gambar barunya di halaman event.');
    }

    public function destroyEventImage(Request $request)
    {
        $event = $this->resolveFormEvent($request);

        $lama = $this->eventThumbnail($event->id);
        $this->saveEventThumbnail($event->id, '');
        $this->deleteThumbnailFile($lama);

        return redirect()->route('admin.event-image', ['event_id' => $event->id])
            ->with('success', 'Gambar event dihapus. Kartu event kembali memakai tampilan cadangan berisi inisial nama event.');
    }

    /**
     * Thumbnail event dari events.json — file itu yang dibaca halaman publik.
     */
    private function eventThumbnail($eventId): string
    {
        foreach (\App\Http\Controllers\HomeController::loadEvents() as $ev) {
            if ($ev['id'] == $eventId) {
                return $ev['thumbnail'] ?? '';
            }
        }

        return '';
    }

    private function saveEventThumbnail($eventId, string $path): void
    {
        $events = \App\Http\Controllers\HomeController::loadEvents();
        $ketemu = false;

        foreach ($events as &$ev) {
            if ($ev['id'] == $eventId) {
                $ev['thumbnail'] = $path;
                $ketemu = true;
                break;
            }
        }
        unset($ev);

        abort_if(! $ketemu, 404, 'Event ini belum terdaftar di halaman publik, jadi gambarnya belum bisa diatur.');

        \App\Http\Controllers\HomeController::saveEvents($events);
    }

    /**
     * Buang berkas gambar yang sudah tidak dipakai event mana pun.
     */
    private function deleteThumbnailFile(string $path): void
    {
        if ($path === '') {
            return;
        }

        // Jangan hapus gambar bawaan / branding
        if (str_contains($path, 'setiketbg') || str_contains($path, 'setiket.webp')) {
            return;
        }

        foreach (\App\Http\Controllers\HomeController::loadEvents() as $ev) {
            if (($ev['thumbnail'] ?? '') === $path) {
                return;
            }
        }

        if (str_starts_with($path, '/storage/')) {
            \Illuminate\Support\Facades\Storage::disk('public')
                ->delete(substr($path, strlen('/storage/')));
        }

        $filename = basename($path);
        @unlink(public_path('images/thumbnails/' . $filename));
        @unlink(public_path('storage/thumbnails/' . $filename));
        @unlink(storage_path('app/public/thumbnails/' . $filename));
    }

    // ===== ADMIN MANAGEMENT =====

    public function admins(Request $request)
    {
        $this->checkSuperAdmin();
        
        $query = \App\Models\User::with('event')->where('role', 'admin')->latest();

        if ($request->has('search') && !empty($request->search)) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $admins = $query->paginate(10)->withQueryString();
        
        // Load events for the selection dropdown
        $events = \App\Models\Event::all();
        
        return view('admin.admins', compact('admins', 'events'));
    }

    public function bulkDestroyAdmin(Request $request)
    {
        $this->checkSuperAdmin();
        $ids = $request->input('ids', []);
        if (!is_array($ids) || empty($ids)) {
            return redirect()->back()->with('error', 'Pilih admin yang ingin dihapus terlebih dahulu.');
        }

        \App\Models\User::whereIn('id', $ids)->where('role', 'admin')->delete();

        return redirect()->route('admin.admins')->with('success', 'Admin terpilih berhasil dihapus!');
    }

    public function storeAdmin(Request $request)
    {
        $this->checkSuperAdmin();
        $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:6',
            'event_id' => 'required|exists:events,id',
        ]);

        $user = \App\Models\User::create([
            'name'     => $request->name,
            'email'    => $request->email,
            'password' => \Illuminate\Support\Facades\Hash::make($request->password),
            'plain_password' => $request->password,
            'role'     => 'admin',
            'event_id' => $request->event_id,
        ]);

        $event = \App\Models\Event::find($request->event_id);
        $eventTitle = $event?->title ?? 'Event';

        // Kirim kredensial akun admin baru ke email yang didaftarkan
        try {
            \Illuminate\Support\Facades\Mail::to($user->email)
                ->send(new \App\Mail\AdminAccountCreatedMail($user, $request->password, $eventTitle));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Mail Error (AdminAccountCreatedMail to ' . $user->email . '): ' . $e->getMessage());
        }

        return redirect()->route('admin.admins')->with('success', 'Admin berhasil ditambahkan dan detail login telah dikirim ke email!');
    }

    public function updateAdmin(Request $request, $id)
    {
        $this->checkSuperAdmin();
        $admin = \App\Models\User::findOrFail($id);

        $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|string|email|max:255|unique:users,email,' . $id,
            'password' => 'nullable|string|min:6',
            'event_id' => 'required|exists:events,id',
        ]);

        $data = [
            'name'     => $request->name,
            'email'    => $request->email,
            'event_id' => $request->event_id,
        ];

        if ($request->filled('password')) {
            $data['password'] = \Illuminate\Support\Facades\Hash::make($request->password);
            $data['plain_password'] = $request->password;
        }

        $admin->update($data);

        return redirect()->route('admin.admins')->with('success', 'Admin berhasil diperbarui!');
    }

    public function destroyAdmin($id)
    {
        $this->checkSuperAdmin();
        $admin = \App\Models\User::findOrFail($id);
        $admin->delete();

        return redirect()->route('admin.admins')->with('success', 'Admin berhasil dihapus!');
    }

    // ===== EVENT CATEGORY MANAGEMENT =====

    public function eventCategories($id)
    {
        $this->checkSuperAdmin();
        
        // Ensure event exists in DB, if not firstOrCreate from JSON fallback
        $dbEvent = \App\Models\Event::find($id);
        if (!$dbEvent) {
            $events = \App\Http\Controllers\HomeController::loadEvents();
            $jsonEvent = collect($events)->firstWhere('id', (int)$id);
            if ($jsonEvent) {
                $dbEvent = \App\Models\Event::create([
                    'id' => $id,
                    'title' => $jsonEvent['nama'] ?? 'SeTiket',
                    'date' => self::parseDateString($jsonEvent['tanggal'] ?? ''),
                    'location' => $jsonEvent['lokasi'] ?? 'City Square',
                    'quota' => 5000
                ]);
            } else {
                abort(404, 'Event tidak ditemukan.');
            }
        }

        // Seed default categories if none exist yet
        if ($dbEvent->categories()->count() === 0) {
            $dbEvent->categories()->createMany([
                ['name' => '3K Fun Walk', 'code' => '3K', 'bib_code' => 'FW', 'price' => 100000],
                ['name' => '5K Night Run', 'code' => '5K', 'bib_code' => 'NR', 'price' => 150000],
                ['name' => '10K Challenger', 'code' => '10K', 'bib_code' => 'CH', 'price' => 250000],
            ]);
        }

        $categories = $dbEvent->categories;
        return view('admin.categories', compact('dbEvent', 'categories'));
    }

    public function storeEventCategory(Request $request, $id)
    {
        $this->checkSuperAdmin();
        
        $request->validate([
            'name'     => 'required|string|max:255',
            'code'     => 'required|string|max:50',
            'bib_code' => 'required|string|max:50',
            'price'    => 'required|integer|min:0',
        ]);

        \App\Models\EventCategory::create([
            'event_id' => $id,
            'name'     => $request->name,
            'code'     => $request->code,
            'bib_code' => $request->bib_code,
            'price'    => $request->price,
        ]);

        return redirect()->route('admin.events.categories', $id)->with('success', 'Kategori berhasil ditambahkan!');
    }

    public function updateEventCategory(Request $request, $category_id)
    {
        $this->checkSuperAdmin();
        
        $category = \App\Models\EventCategory::findOrFail($category_id);

        $request->validate([
            'name'     => 'required|string|max:255',
            'code'     => 'required|string|max:50',
            'bib_code' => 'required|string|max:50',
            'price'    => 'required|integer|min:0',
        ]);

        $category->update([
            'name'     => $request->name,
            'code'     => $request->code,
            'bib_code' => $request->bib_code,
            'price'    => $request->price,
        ]);

        return redirect()->route('admin.events.categories', $category->event_id)->with('success', 'Kategori berhasil diperbarui!');
    }

    public function destroyEventCategory($category_id)
    {
        $this->checkSuperAdmin();
        
        $category = \App\Models\EventCategory::findOrFail($category_id);
        $eventId = $category->event_id;
        $category->delete();

        return redirect()->route('admin.events.categories', $eventId)->with('success', 'Kategori berhasil dihapus!');
    }

    // ===== REKENING TUJUAN TRANSFER PER EVENT =====

    /**
     * Daftar rekening sebuah event.
     *
     * Admin event boleh melihat rekening event yang dia tangani — dia yang
     * mencocokkan bukti transfer masuk. Yang boleh mengubahnya hanya super admin.
     */
    public function paymentAccounts(Request $request)
    {
        $event = $this->resolveFormEvent($request);

        $accounts = $event->paymentAccounts()->get();

        $events = auth()->user()->isSuperAdmin()
            ? \App\Models\Event::orderBy('id')->get()
            : collect([$event]);

        return view('admin.payment-accounts', compact('event', 'accounts', 'events'));
    }

    public function storePaymentAccount(Request $request)
    {
        $this->checkSuperAdmin();

        $request->validate([
            'event_id' => 'required|exists:events,id',
            'bank_name' => 'required|string|max:255',
            'account_number' => 'required|string|max:64',
            'account_holder' => 'required|string|max:255',
        ], $this->paymentAccountMessages());

        $event = \App\Models\Event::findOrFail($request->event_id);

        \App\Models\EventPaymentAccount::create([
            'event_id' => $event->id,
            'bank_name' => $request->bank_name,
            'account_number' => $request->account_number,
            'account_holder' => $request->account_holder,
            'is_active' => true,
            'sort_order' => (int) $event->paymentAccounts()->max('sort_order') + 10,
        ]);

        return redirect()->route('admin.payment-accounts', ['event_id' => $event->id])
            ->with('success', 'Rekening berhasil ditambahkan.');
    }

    public function updatePaymentAccount(Request $request, $id)
    {
        $this->checkSuperAdmin();

        $account = \App\Models\EventPaymentAccount::findOrFail($id);

        $request->validate([
            'bank_name' => 'required|string|max:255',
            'account_number' => 'required|string|max:64',
            'account_holder' => 'required|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
        ], $this->paymentAccountMessages());

        $account->update([
            'bank_name' => $request->bank_name,
            'account_number' => $request->account_number,
            'account_holder' => $request->account_holder,
            'is_active' => $request->boolean('is_active'),
            'sort_order' => $request->filled('sort_order') ? (int) $request->sort_order : $account->sort_order,
        ]);

        return redirect()->route('admin.payment-accounts', ['event_id' => $account->event_id])
            ->with('success', 'Rekening berhasil diperbarui. Pesanan lama tetap menyimpan nomor rekening yang berlaku saat itu.');
    }

    public function destroyPaymentAccount($id)
    {
        $this->checkSuperAdmin();

        $account = \App\Models\EventPaymentAccount::findOrFail($id);
        $eventId = $account->event_id;

        // Pesanan yang terlanjur memakai rekening ini tidak ikut terhapus —
        // kolom snapshot pada pesanan sudah menyimpan nomornya.
        $account->delete();

        return redirect()->route('admin.payment-accounts', ['event_id' => $eventId])
            ->with('success', 'Rekening dihapus. Pesanan yang sudah memakainya tetap menyimpan nomor rekening lamanya.');
    }

    private function paymentAccountMessages(): array
    {
        return [
            'bank_name.required' => 'Nama bank / e-wallet wajib diisi.',
            'account_number.required' => 'Nomor rekening / nomor HP wajib diisi.',
            'account_holder.required' => 'Nama pemilik rekening wajib diisi.',
        ];
    }

    // ===== FORMULIR PENDAFTARAN PER EVENT =====

    /**
     * Event yang boleh diatur formulirnya oleh user yang sedang login.
     *
     * Admin hanya boleh event yang ditugaskan kepadanya; super admin bebas
     * memilih event mana pun lewat ?event_id=.
     */
    private function resolveFormEvent(Request $request): \App\Models\Event
    {
        $user = auth()->user();

        if ($user->role === 'admin') {
            if (! $user->event_id) {
                abort(403, 'Akun admin ini belum ditugaskan ke event mana pun. Hubungi Super Admin.');
            }

            return \App\Models\Event::findOrFail($user->event_id);
        }

        $eventId = $request->input('event_id') ?? \App\Models\Event::orderBy('id')->value('id');

        abort_if(! $eventId, 404, 'Belum ada event yang bisa diatur.');

        return \App\Models\Event::findOrFail($eventId);
    }

    /**
     * Pastikan field yang disentuh benar-benar milik event yang boleh diakses.
     */
    private function authorizeFieldEvent(\App\Models\EventFormField $field): void
    {
        $user = auth()->user();

        if ($user->role === 'admin' && $field->event_id !== $user->event_id) {
            abort(403, 'Field ini milik event lain.');
        }
    }

    public function formFields(Request $request)
    {
        $event = $this->resolveFormEvent($request);

        \App\Models\EventFormField::ensureCoreFields($event->id);

        $coreFields = $event->formFields()->where('is_core', true)->get();
        $customFields = $event->formFields()->where('is_core', false)->get();
        $categories = $event->categories()->get();

        // Dropdown pemilih event, hanya relevan untuk super admin.
        $events = auth()->user()->isSuperAdmin()
            ? \App\Models\Event::orderBy('id')->get()
            : collect([$event]);

        return view('admin.form-fields', compact('event', 'coreFields', 'customFields', 'events', 'categories'));
    }

    public function storeFormField(Request $request)
    {
        $event = $this->resolveFormEvent($request);

        $request->validate([
            'label' => 'required|string|max:255',
            'type' => ['required', \Illuminate\Validation\Rule::in(array_keys(\App\Models\EventFormField::CUSTOM_TYPES))],
            'placeholder' => 'nullable|string|max:255',
            'help_text' => 'nullable|string|max:255',
            'required' => 'nullable|boolean',
            'applicable_categories' => 'nullable|array',
            'applicable_categories.*' => 'string|max:50',
        ], [
            'label.required' => 'Nama pertanyaan wajib diisi.',
            'type.in' => 'Tipe field tidak dikenal.',
        ]);

        $applicable = array_values(array_filter((array) $request->input('applicable_categories', [])));

        \App\Models\EventFormField::create([
            'event_id' => $event->id,
            'key' => \App\Models\EventFormField::makeKey($event->id, $request->label),
            'label' => $request->label,
            'type' => $request->type,
            'is_core' => false,
            'enabled' => true,
            'required' => $request->boolean('required'),
            'applicable_categories' => ! empty($applicable) ? $applicable : null,
            'placeholder' => $request->placeholder,
            'help_text' => $request->help_text,
            'sort_order' => (int) $event->formFields()->max('sort_order') + 10,
        ]);

        return redirect()->route('admin.form-fields', ['event_id' => $event->id])
            ->with('success', 'Field "'.$request->label.'" berhasil ditambahkan ke formulir.');
    }

    public function updateFormField(Request $request, $id)
    {
        $field = \App\Models\EventFormField::findOrFail($id);
        $this->authorizeFieldEvent($field);

        $request->validate([
            'label' => 'required|string|max:255',
            'placeholder' => 'nullable|string|max:255',
            'help_text' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
            'applicable_categories' => 'nullable|array',
            'applicable_categories.*' => 'string|max:50',
        ]);

        $data = [
            'label' => $request->label,
            'placeholder' => $request->placeholder,
            'help_text' => $request->help_text,
            'required' => $request->boolean('required'),
            'enabled' => $request->boolean('enabled'),
        ];

        if ($request->filled('sort_order')) {
            $data['sort_order'] = (int) $request->sort_order;
        }

        // Tipe field bawaan tidak boleh diubah — kolomnya sudah tetap di
        // tabel participants.
        if (! $field->is_core) {
            if ($request->filled('type')) {
                $request->validate([
                    'type' => \Illuminate\Validation\Rule::in(array_keys(\App\Models\EventFormField::CUSTOM_TYPES)),
                ]);
                $data['type'] = $request->type;
            }
            if (! $request->wantsJson()) {
                $applicable = array_values(array_filter((array) $request->input('applicable_categories', [])));
                $data['applicable_categories'] = ! empty($applicable) ? $applicable : null;
            }
        }

        $field->update($data);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Field "' . $field->label . '" berhasil disimpan.',
                'field' => [
                    'id' => $field->id,
                    'enabled' => (bool) $field->enabled,
                    'required' => (bool) $field->required,
                ],
            ]);
        }

        return redirect()->route('admin.form-fields', ['event_id' => $field->event_id])
            ->with('success', 'Field "'.$field->label.'" berhasil diperbarui.');
    }

    public function bulkUpdateFormFields(Request $request)
    {
        $event = $this->resolveFormEvent($request);

        $validated = $request->validate([
            'fields' => 'required|array',
            'fields.*.id' => 'required|integer|exists:event_form_fields,id',
            'fields.*.label' => 'required|string|max:255',
            'fields.*.help_text' => 'nullable|string|max:255',
            'fields.*.sort_order' => 'nullable|integer|min:0',
            'fields.*.type' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(\App\Models\EventFormField::CUSTOM_TYPES))],
            'fields.*.enabled' => 'nullable|boolean',
            'fields.*.required' => 'nullable|boolean',
            'fields.*.applicable_categories' => 'nullable|array',
            'fields.*.applicable_categories.*' => 'string|max:50',
        ]);

        \Illuminate\Support\Facades\DB::transaction(function () use ($validated, $event) {
            foreach ($validated['fields'] as $item) {
                $field = \App\Models\EventFormField::where('id', $item['id'])
                    ->where('event_id', $event->id)
                    ->first();

                if (! $field) {
                    continue;
                }

                $data = [
                    'label' => $item['label'],
                    'help_text' => $item['help_text'] ?? null,
                    'enabled' => ! empty($item['enabled']),
                    'required' => ! empty($item['required']),
                ];

                if (isset($item['sort_order']) && $item['sort_order'] !== '') {
                    $data['sort_order'] = (int) $item['sort_order'];
                }

                if (! $field->is_core) {
                    if (! empty($item['type'])) {
                        $data['type'] = $item['type'];
                    }
                    $applicable = array_values(array_filter((array) ($item['applicable_categories'] ?? [])));
                    $data['applicable_categories'] = ! empty($applicable) ? $applicable : null;
                }

                $field->update($data);
            }
        });

        return redirect()->route('admin.form-fields', ['event_id' => $event->id])
            ->with('success', 'Semua perubahan konfigurasi formulir berhasil disimpan!');
    }

    public function destroyFormField($id)
    {
        $field = \App\Models\EventFormField::findOrFail($id);
        $this->authorizeFieldEvent($field);

        if ($field->is_core) {
            return redirect()->back()->with('error', 'Field bawaan tidak bisa dihapus. Nonaktifkan saja kalau tidak dibutuhkan.');
        }

        $eventId = $field->event_id;
        $label = $field->label;
        $field->delete();

        return redirect()->route('admin.form-fields', ['event_id' => $eventId])
            ->with('success', 'Field "'.$label.'" dihapus. Jawaban peserta yang sudah terlanjur masuk tetap tersimpan.');
    }

    public function restoreDump(Request $request)
    {
        $this->checkSuperAdmin();
        $ok = \App\Services\RestoreService::runRestore();
        if ($ok) {
            return redirect()->back()->with('success', 'Data event dan transaksi Masta Unimus & Explore The Moment berhasil direstore!');
        }
        return redirect()->back()->with('error', 'Gagal merestore database. Cek file log sistem.');
    }

    // ===== BANNER SLIDER MANAGEMENT =====

    public function banners(Request $request)
    {
        $this->checkSuperAdmin();
        $banners = \App\Services\BannerService::loadBanners();

        // Urutkan berdasarkan sort_order menaik
        usort($banners, function ($a, $b) {
            $orderA = (int) ($a['sort_order'] ?? 0);
            $orderB = (int) ($b['sort_order'] ?? 0);
            return $orderA <=> $orderB;
        });

        // Ambil daftar event aktif untuk opsi cepat pemilih URL target
        $activeEvents = collect(\App\Http\Controllers\HomeController::loadEvents())
            ->filter(fn ($e) => ($e['kategori'] ?? '') !== 'ended')
            ->values();

        return view('admin.banners', compact('banners', 'activeEvents'));
    }

    public function storeBanner(Request $request)
    {
        $this->checkSuperAdmin();

        $request->validate([
            'title' => 'required|string|max:255',
            'subtitle' => 'nullable|string|max:255',
            'badge_text' => 'nullable|string|max:50',
            'button_text' => 'nullable|string|max:50',
            'target_url' => 'nullable|string|max:500',
            'sort_order' => 'nullable|integer|min:0',
            'image' => 'nullable|image|mimes:jpeg,png,webp,jpg|max:2048',
            'image_url' => 'nullable|string|max:500',
        ], [
            'title.required' => 'Judul banner wajib diisi.',
            'image.image' => 'Berkas harus berupa gambar.',
            'image.mimes' => 'Format gambar harus WebP, JPG, atau PNG.',
            'image.max' => 'Ukuran gambar maksimal 2 MB.',
        ]);

        if (! $request->hasFile('image') && empty(trim((string) $request->input('image_url')))) {
            return back()->withInput()->with('error', 'Pilih berkas gambar banner yang ingin diunggah atau masukkan URL gambar.');
        }

        if ($request->hasFile('image')) {
            $imageUrl = \App\Services\BannerService::storeBannerFile($request->file('image'));
        } else {
            $imageUrl = trim((string) $request->input('image_url'));
        }

        $banners = \App\Services\BannerService::loadBanners();
        $newId = (string) (time() . rand(100, 999));

        $maxSort = 0;
        foreach ($banners as $b) {
            if ((int) ($b['sort_order'] ?? 0) > $maxSort) {
                $maxSort = (int) ($b['sort_order'] ?? 0);
            }
        }

        $newBanner = [
            'id' => $newId,
            'title' => trim($request->input('title')),
            'subtitle' => trim((string) $request->input('subtitle')),
            'badge_text' => trim((string) $request->input('badge_text')) ?: 'Featured Event',
            'button_text' => trim((string) $request->input('button_text')) ?: 'Beli Tiketnya di Sini',
            'target_url' => trim((string) $request->input('target_url')) ?: route('home'),
            'image_url' => $imageUrl,
            'has_overlay' => $request->has('has_overlay') ? (bool) $request->boolean('has_overlay') : true,
            'is_active' => true,
            'sort_order' => $request->filled('sort_order') ? (int) $request->input('sort_order') : ($maxSort + 1),
            'created_at' => date('Y-m-d H:i:s'),
        ];

        $banners[] = $newBanner;
        \App\Services\BannerService::saveBanners($banners);

        return redirect()->route('admin.banners')
            ->with('success', 'Banner slider baru berhasil ditambahkan.');
    }

    public function updateBanner(Request $request, $id)
    {
        $this->checkSuperAdmin();

        $request->validate([
            'title' => 'required|string|max:255',
            'subtitle' => 'nullable|string|max:255',
            'badge_text' => 'nullable|string|max:50',
            'button_text' => 'nullable|string|max:50',
            'target_url' => 'nullable|string|max:500',
            'sort_order' => 'nullable|integer|min:0',
            'image' => 'nullable|image|mimes:jpeg,png,webp,jpg|max:2048',
            'image_url' => 'nullable|string|max:500',
        ], [
            'title.required' => 'Judul banner wajib diisi.',
            'image.image' => 'Berkas harus berupa gambar.',
            'image.mimes' => 'Format gambar harus WebP, JPG, atau PNG.',
            'image.max' => 'Ukuran gambar maksimal 2 MB.',
        ]);

        $banners = \App\Services\BannerService::loadBanners();
        $found = false;

        foreach ($banners as &$banner) {
            if ((string) ($banner['id'] ?? '') === (string) $id) {
                $found = true;
                $banner['title'] = trim($request->input('title'));
                $banner['subtitle'] = trim((string) $request->input('subtitle'));
                $banner['badge_text'] = trim((string) $request->input('badge_text')) ?: 'Featured Event';
                $banner['button_text'] = trim((string) $request->input('button_text')) ?: 'Beli Tiketnya di Sini';
                $banner['target_url'] = trim((string) $request->input('target_url')) ?: route('home');
                $banner['has_overlay'] = $request->has('has_overlay') ? (bool) $request->boolean('has_overlay') : false;
                
                if ($request->filled('sort_order')) {
                    $banner['sort_order'] = (int) $request->input('sort_order');
                }

                if ($request->hasFile('image')) {
                    $oldImage = $banner['image_url'] ?? '';
                    $banner['image_url'] = \App\Services\BannerService::storeBannerFile($request->file('image'));
                    \App\Services\BannerService::deleteBannerFile($oldImage);
                } elseif ($request->filled('image_url')) {
                    $banner['image_url'] = trim($request->input('image_url'));
                }
                break;
            }
        }
        unset($banner);

        if (! $found) {
            return redirect()->route('admin.banners')->with('error', 'Banner slider tidak ditemukan.');
        }

        \App\Services\BannerService::saveBanners($banners);

        return redirect()->route('admin.banners')
            ->with('success', 'Banner slider berhasil diperbarui.');
    }

    public function toggleBanner(Request $request, $id)
    {
        $this->checkSuperAdmin();
        $banners = \App\Services\BannerService::loadBanners();
        $found = false;
        $newState = true;

        foreach ($banners as &$banner) {
            if ((string) ($banner['id'] ?? '') === (string) $id) {
                $found = true;
                $banner['is_active'] = empty($banner['is_active']);
                $newState = $banner['is_active'];
                break;
            }
        }
        unset($banner);

        if (! $found) {
            return redirect()->route('admin.banners')->with('error', 'Banner slider tidak ditemukan.');
        }

        \App\Services\BannerService::saveBanners($banners);

        $statusText = $newState ? 'diaktifkan dan akan tampil di homepage' : 'dinonaktifkan';
        return redirect()->route('admin.banners')
            ->with('success', "Banner slider berhasil {$statusText}.");
    }

    public function destroyBanner($id)
    {
        $this->checkSuperAdmin();
        $banners = \App\Services\BannerService::loadBanners();
        $filtered = [];
        $found = false;

        foreach ($banners as $banner) {
            if ((string) ($banner['id'] ?? '') === (string) $id) {
                $found = true;
                \App\Services\BannerService::deleteBannerFile($banner['image_url'] ?? '');
            } else {
                $filtered[] = $banner;
            }
        }

        if (! $found) {
            return redirect()->route('admin.banners')->with('error', 'Banner slider tidak ditemukan.');
        }

        \App\Services\BannerService::saveBanners($filtered);

        return redirect()->route('admin.banners')
            ->with('success', 'Banner slider berhasil dihapus.');
    }

    // ===== VOUCHER MANAGEMENT (SUPER ADMIN) =====

    public function vouchers()
    {
        $this->checkSuperAdmin();
        $vouchers = \App\Models\Voucher::with('event')->latest()->get();
        $events = \App\Models\Event::orderBy('id')->get();

        return view('admin.vouchers', compact('vouchers', 'events'));
    }

    public function storeVoucher(Request $request)
    {
        $this->checkSuperAdmin();

        $code = strtoupper(trim((string) $request->input('code', '')));
        $request->merge(['code' => $code]);

        $validated = $request->validate([
            'code' => 'required|string|max:50|alpha_dash|unique:vouchers,code',
            'name' => 'nullable|string|max:255',
            'event_id' => 'nullable|exists:events,id',
            'discount_type' => 'required|in:fixed,percent,set_price',
            'discount_value' => 'required|numeric|min:1',
            'max_discount' => 'nullable|numeric|min:0',
            'min_purchase' => 'nullable|numeric|min:0',
            'usage_limit' => 'nullable|integer|min:1',
            'valid_from' => 'nullable|date',
            'valid_until' => 'nullable|date|after_or_equal:valid_from',
        ], [
            'code.unique' => 'Kode voucher tersebut sudah digunakan.',
            'code.alpha_dash' => 'Kode voucher hanya boleh huruf, angka, tanda hubung (-), atau garis bawah (_).',
            'discount_value.min' => 'Nilai potongan minimal 1.',
            'valid_until.after_or_equal' => 'Tanggal berakhir harus sama atau setelah tanggal mulai.',
        ]);

        if ($validated['discount_type'] === 'percent' && (float) $validated['discount_value'] > 100) {
            return redirect()->back()->withInput()->with('error', 'Persentase diskon tidak boleh lebih dari 100%.');
        }

        \App\Models\Voucher::create([
            'code' => $validated['code'],
            'name' => $validated['name'] ?? null,
            'event_id' => $validated['event_id'] ?: null,
            'discount_type' => $validated['discount_type'],
            'discount_value' => $validated['discount_value'],
            'max_discount' => $validated['discount_type'] === 'percent' ? ($validated['max_discount'] ?? null) : null,
            'min_purchase' => $validated['min_purchase'] ?? 0,
            'usage_limit' => $validated['usage_limit'] ?? null,
            'valid_from' => $validated['valid_from'] ?? null,
            'valid_until' => $validated['valid_until'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('admin.vouchers')->with('success', 'Voucher "' . $validated['code'] . '" berhasil dibuat!');
    }

    public function updateVoucher(Request $request, $id)
    {
        $this->checkSuperAdmin();
        $voucher = \App\Models\Voucher::findOrFail($id);

        $code = strtoupper(trim((string) $request->input('code', '')));
        $request->merge(['code' => $code]);

        $validated = $request->validate([
            'code' => 'required|string|max:50|alpha_dash|unique:vouchers,code,' . $voucher->id,
            'name' => 'nullable|string|max:255',
            'event_id' => 'nullable|exists:events,id',
            'discount_type' => 'required|in:fixed,percent,set_price',
            'discount_value' => 'required|numeric|min:1',
            'max_discount' => 'nullable|numeric|min:0',
            'min_purchase' => 'nullable|numeric|min:0',
            'usage_limit' => 'nullable|integer|min:1',
            'valid_from' => 'nullable|date',
            'valid_until' => 'nullable|date|after_or_equal:valid_from',
        ]);

        if ($validated['discount_type'] === 'percent' && (float) $validated['discount_value'] > 100) {
            return redirect()->back()->with('error', 'Persentase diskon tidak boleh lebih dari 100%.');
        }

        $voucher->update([
            'code' => $validated['code'],
            'name' => $validated['name'] ?? null,
            'event_id' => $validated['event_id'] ?: null,
            'discount_type' => $validated['discount_type'],
            'discount_value' => $validated['discount_value'],
            'max_discount' => $validated['discount_type'] === 'percent' ? ($validated['max_discount'] ?? null) : null,
            'min_purchase' => $validated['min_purchase'] ?? 0,
            'usage_limit' => $validated['usage_limit'] ?? null,
            'valid_from' => $validated['valid_from'] ?? null,
            'valid_until' => $validated['valid_until'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('admin.vouchers')->with('success', 'Voucher "' . $voucher->code . '" berhasil diperbarui!');
    }

    public function toggleVoucher($id)
    {
        $this->checkSuperAdmin();
        $voucher = \App\Models\Voucher::findOrFail($id);
        $voucher->update(['is_active' => ! $voucher->is_active]);

        return redirect()->route('admin.vouchers')
            ->with('success', 'Voucher "' . $voucher->code . '" ' . ($voucher->is_active ? 'diaktifkan' : 'dinonaktifkan') . '.');
    }

    public function destroyVoucher($id)
    {
        $this->checkSuperAdmin();
        $voucher = \App\Models\Voucher::findOrFail($id);
        $code = $voucher->code;
        $voucher->delete();

        return redirect()->route('admin.vouchers')->with('success', 'Voucher "' . $code . '" berhasil dihapus.');
    }

    public function clearSystemCache()
    {
        try {
            \Illuminate\Support\Facades\Artisan::call('optimize:clear');
            return redirect()->route('admin.dashboard')->with('success', 'Cache sistem (route, view, config) berhasil dibersihkan.');
        } catch (\Throwable $e) {
            return redirect()->route('admin.dashboard')->with('error', 'Gagal membersihkan cache: ' . $e->getMessage());
        }
    }
}
