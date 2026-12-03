<?php

namespace App\Livewire\Cssd;

use App\Enums\PackageQcStage;
use App\Enums\PackageType;
use App\Enums\PackageStatus;
use App\Enums\ScanInputMethod;
use App\Models\DeliveryOrder;
use App\Models\InstrumentSet;
use App\Models\Item;
use App\Models\Package;
use App\Services\DeliveryOrderService;
use App\Services\PackageTransitionService;
use Livewire\Component;

/**
 * Pendataan fisik isi kiriman ("Pendataan Paket per Order dari Unit").
 * Dua jalur sesuai alur: Per Set atau Per Barang.
 */
class OrderIntake extends Component
{
    public DeliveryOrder $order;

    /** @var array<int, array{line_type: string, instrument_set_id: string, item_id: string, quantity: int, notes: string, set_checks: array}> */
    public array $lines = [];

    public function mount(DeliveryOrder $order): void
    {
        $this->authorize('view', $order);
        $this->order = $order;

        if (auth()->user()->can('recordIntake', $order)) {
            $this->addLine();
        }
    }

    public function addLine(): void
    {
        $this->lines[] = [
            'line_type' => PackageType::Set->value,
            'instrument_set_id' => '',
            'item_id' => '',
            'quantity' => 1,
            'notes' => '',
            'set_checks' => [],
        ];
    }

    /**
     * Isi baris pendataan dari deklarasi unit (paket + katalog), dikelompokkan
     * per set/alat. Hanya titik awal — petugas WAJIB mengoreksi jumlahnya
     * sesuai hitung fisik sebelum menyimpan.
     */
    public function prefillFromDeclaration(): void
    {
        $this->authorize('recordIntake', $this->order);

        $rows = [];
        $add = function (string $type, ?int $setId, ?int $itemId, int $qty) use (&$rows) {
            $key = $type.'-'.($setId ?? $itemId);
            $rows[$key] ??= ['type' => $type, 'set' => $setId, 'item' => $itemId, 'qty' => 0];
            $rows[$key]['qty'] += $qty;
        };

        // Order baru: deklarasi berupa nama + jumlah (paketnya sekadar hasil pencocokan).
        // Order lama: deklarasi berupa paket yang dipilih satu per satu.
        if ($this->order->declaredItems->isEmpty()) {
            foreach ($this->order->declaredPackages as $package) {
                $add($package->package_type->value, $package->instrument_set_id, $package->item_id, 1);
            }
        }

        foreach ($this->order->declaredItems as $declared) {
            $add($declared->package_type->value, $declared->instrument_set_id, $declared->item_id, $declared->quantity);
        }

        if ($rows === []) {
            return;
        }

        $this->lines = [];
        foreach (array_values($rows) as $index => $row) {
            $this->lines[] = [
                'line_type' => $row['type'],
                'instrument_set_id' => $row['set'] ? (string) $row['set'] : '',
                'item_id' => $row['item'] ? (string) $row['item'] : '',
                'quantity' => $row['qty'],
                'notes' => '',
                'set_checks' => [],
            ];

            if ($row['type'] === PackageType::Set->value) {
                $this->syncSetChecks($index, $row['set']);
            }
        }

        session()->flash('status', 'Baris pendataan diisi dari deklarasi unit. Cocokkan dengan hitung fisik sebelum menyimpan.');
    }

    public function removeLine(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
    }

    /**
     * Mengosongkan pilihan lawan saat jenis baris diganti, dan menyusun ulang
     * checklist isi set saat set yang dipilih berganti.
     * $key bernilai null bila seluruh array lines diganti sekaligus — abaikan kasus itu.
     */
    public function updatedLines($value, ?string $key = null): void
    {
        if ($key === null) {
            return;
        }

        if (str_ends_with($key, '.line_type')) {
            $index = (int) explode('.', $key)[0];

            $this->lines[$index]['instrument_set_id'] = '';
            $this->lines[$index]['item_id'] = '';
            $this->lines[$index]['set_checks'] = [];

            return;
        }

        if (str_ends_with($key, '.instrument_set_id')) {
            $index = (int) explode('.', $key)[0];

            $this->syncSetChecks($index, $value !== '' ? (int) $value : null);
        }
    }

    /** Mengisi checklist dengan daftar alat anggota set yang baru dipilih (default: semua dicentang). */
    private function syncSetChecks(int $index, ?int $setId): void
    {
        if (! $setId) {
            $this->lines[$index]['set_checks'] = [];

            return;
        }

        $set = InstrumentSet::with('items')->find($setId);

        $this->lines[$index]['set_checks'] = $set
            ? $set->items->map(fn (Item $item) => [
                'item_id' => $item->id,
                'name' => $item->name,
                'expected_quantity' => $item->pivot->quantity,
                'is_present' => true,
                'note' => '',
            ])->all()
            : [];
    }

    /**
     * Tujuan tahap berikutnya untuk pemindahan MASSAL per order — hanya untuk
     * tahap yang murni linear (tidak ada checklist QC di titik itu) DAN alat
     * belum ditempel barcode fisik (baru ditempel saat Packaging), jadi
     * memang tidak masuk akal disuruh discan/dibuka satu-satu.
     *
     * @return array<string, PackageStatus>
     */
    private function bulkAdvanceTargets(): array
    {
        return [
            PackageStatus::ReturnedDirty->value => PackageStatus::DirtyZoneWashing,
            PackageStatus::DirtyZoneWashing->value => PackageStatus::DirtyZoneDrying,
            PackageStatus::DirtyZoneDrying->value => PackageStatus::CleanlinessCheckPending,
        ];
    }

    /**
     * Pindahkan SEKALIGUS seluruh alat pada order ini yang masih berada di
     * $fromStatus ke tahap berikutnya. Tiap alat tetap dapat baris jejak
     * audit sendiri (pelaku, jam, metode) lewat PackageTransitionService —
     * cuma dipicu satu tombol untuk semua, bukan satu-satu buka detail alat.
     */
    public function advanceZoneGroup(string $fromStatus, PackageTransitionService $transitions, DeliveryOrderService $orders): void
    {
        $this->authorize('advanceStage', Package::class);

        $targets = $this->bulkAdvanceTargets();

        if (! isset($targets[$fromStatus])) {
            return;
        }

        $target = $targets[$fromStatus];
        $user = auth()->user();

        $packages = $this->order->packages()->where('status', $fromStatus)->get();

        $moved = 0;
        foreach ($packages as $package) {
            if ($transitions->transition($package, $target, $user, ScanInputMethod::Manual, 'Tindakan massal per order')) {
                $moved++;
            }
        }

        $orders->syncStatus($this->order, $user);
        $this->order->refresh();

        session()->flash('status', $moved > 0
            ? "{$moved} alat dipindah ke tahap \"{$target->label()}\"."
            : 'Tidak ada alat yang dipindahkan.');
    }

    public function save(DeliveryOrderService $service): void
    {
        $this->authorize('recordIntake', $this->order);

        if ($this->lines === []) {
            $this->addError('lines', 'Tambahkan minimal satu baris pendataan.');

            return;
        }

        $this->validate($this->rules(), [], $this->validationAttributes());

        $payload = collect($this->lines)->map(fn (array $row) => [
            'line_type' => $row['line_type'],
            'instrument_set_id' => $row['line_type'] === PackageType::Set->value ? (int) $row['instrument_set_id'] : null,
            'item_id' => $row['line_type'] === PackageType::Individual->value ? (int) $row['item_id'] : null,
            'quantity' => (int) $row['quantity'],
            'notes' => $row['notes'] ?: null,
            'set_checks' => $row['line_type'] === PackageType::Set->value ? ($row['set_checks'] ?? []) : [],
        ])->all();

        $service->recordIntake($this->order, auth()->user(), $payload);

        $this->order->refresh();
        $this->lines = [];

        session()->flash('status', 'Pendataan tersimpan. Label QR sudah dibuat dan unit sudah diberi notifikasi.');
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        $rules = [
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.line_type' => ['required', 'in:set,individual'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'lines.*.notes' => ['nullable', 'string', 'max:500'],
            'lines.*.set_checks.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'lines.*.set_checks.*.is_present' => ['boolean'],
            'lines.*.set_checks.*.note' => ['nullable', 'string', 'max:255'],
        ];

        // Kolom yang wajib diisi berbeda tergantung jalur pendataan tiap baris.
        foreach ($this->lines as $index => $row) {
            if (($row['line_type'] ?? null) === PackageType::Set->value) {
                $rules["lines.{$index}.instrument_set_id"] = ['required', 'exists:instrument_sets,id'];
            } else {
                $rules["lines.{$index}.item_id"] = ['required', 'exists:items,id'];
            }
        }

        return $rules;
    }

    /** @return array<string, string> */
    private function validationAttributes(): array
    {
        $attributes = [];

        foreach (array_keys($this->lines) as $index) {
            $no = $index + 1;
            $attributes["lines.{$index}.instrument_set_id"] = "set pada baris {$no}";
            $attributes["lines.{$index}.item_id"] = "alat pada baris {$no}";
            $attributes["lines.{$index}.quantity"] = "jumlah pada baris {$no}";
        }

        return $attributes;
    }

    public function render()
    {
        $this->order->load(['originUnit', 'submittedBy', 'intakeRecordedBy']);

        return view('livewire.cssd.order-intake', [
            'canRecord' => auth()->user()->can('recordIntake', $this->order),
            'setOptions' => InstrumentSet::active()->orderBy('name')->get(['id', 'code', 'name']),
            'itemOptions' => Item::active()->orderBy('code')->get(['id', 'code', 'name']),
            'recordedLines' => $this->order->lines()->with(['instrumentSet', 'item', 'recordedBy', 'itemChecks.item'])->get(),
            // Alat yang lagi menunggu checklist QC dinaikkan ke atas — itu pekerjaan
            // yang menahan alur, supaya tim di zona terkait langsung tahu alat mana
            // yang perlu ditindaklanjuti tanpa harus menyisir seluruh daftar.
            'packages' => $this->order->packages()->with(['instrumentSet', 'item'])->orderBy('public_code')->get()
                ->sortBy(fn ($package) => PackageQcStage::forStatus($package->status) ? 0 : 1)
                ->values(),
            // Deklarasi unit saat membuat order — rujukan pembanding SAJA untuk hitung
            // fisik CSSD, bukan pengganti pendataan resmi (yang tetap dilakukan di bawah).
            'declaredPackages' => $this->order->declaredPackages()->with(['instrumentSet', 'item'])->get(),
            'declaredItems' => $this->order->declaredItems()->with(['instrumentSet', 'item'])->get(),
            // Ringkasan per tahap linear di zona kotor — belum ada barcode fisik di
            // titik ini, jadi ditampilkan sebagai jumlah per tahap + satu tombol
            // pindah massal, bukan daftar per-alat yang harus dibuka satu-satu.
            'dirtyZoneGroups' => $this->order->packages()
                ->whereIn('status', array_keys($this->bulkAdvanceTargets()))
                ->get()
                ->groupBy(fn (Package $b) => $b->status->value)
                ->map(fn ($group, $statusValue) => [
                    'status' => PackageStatus::from($statusValue),
                    'count' => $group->count(),
                ])
                ->sortBy(fn (array $g) => array_search($g['status']->value, array_keys($this->bulkAdvanceTargets())))
                ->values(),
        ]);
    }
}
