<?php

namespace App\Livewire\Unit;

use App\Enums\HandoverMethod;
use App\Enums\PackageStatus;
use App\Enums\PackageType;
use App\Enums\PickupLocationRequestStatus;
use App\Enums\UnitType;
use App\Models\DeliveryOrder;
use App\Models\InstrumentSet;
use App\Models\Item;
use App\Models\Package;
use App\Models\PickupLocation;
use App\Models\PickupLocationRequest;
use App\Services\DeliveryOrderService;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Form order pengiriman alat kotor ke CSSD (lihat docs/ALUR_SISTEM.md bagian 3–4).
 *
 * Unit wajib mendeklarasikan isi kiriman + foto bukti. Deklarasi punya dua sumber:
 *  - paket yang sudah ditandai "dipakai" di menu Pendataan Alat di Unit, dan/atau
 *  - alat dari katalog (set/alat + jumlah) untuk alat yang belum punya paket di
 *    sistem — mis. order pertama unit yang belum pernah menerima paket dari CSSD.
 * Deklarasi hanya pembanding; hitung fisik resmi tetap dilakukan CSSD.
 *
 * Cara serah: IBS selalu dijemput CSSD. Unit lain memilih diantar sendiri
 * atau minta dijemput.
 */
class OrderCreate extends Component
{
    use WithFileUploads;

    public string $handover_method = '';

    public string $courier_name = '';

    public string $sent_at = '';

    public int $box_count = 1;

    public bool $is_cito = false;

    public string $needed_at = '';

    public string $pickup_location_id = '';

    public string $new_location_name = '';

    public string $notes = '';

    public $photos = [];

    /**
     * Paket yang sudah ditandai dipakai dan ikut dikirim balik.
     *
     * @var array<int, array{package_id: string}>
     */
    public array $declaredLines = [];

    /**
     * Alat dari katalog yang belum punya paket di sistem.
     *
     * @var array<int, array{package_type: string, instrument_set_id: string, item_id: string, quantity: int}>
     */
    public array $catalogLines = [];

    public function mount(): void
    {
        $this->authorize('create', DeliveryOrder::class);

        $this->handover_method = $this->isIbs()
            ? HandoverMethod::CssdPickup->value
            : HandoverMethod::UnitDelivery->value;
        $this->courier_name = auth()->user()->name;
        $this->sent_at = now()->format('Y-m-d\TH:i');
        $this->addDeclaredLine();
    }

    private function isIbs(): bool
    {
        return auth()->user()->unit?->type === UnitType::IbsOk;
    }

    public function addDeclaredLine(): void
    {
        $this->declaredLines[] = ['package_id' => ''];
    }

    public function removeDeclaredLine(int $index): void
    {
        unset($this->declaredLines[$index]);
        $this->declaredLines = array_values($this->declaredLines);
    }

    public function addCatalogLine(): void
    {
        $this->catalogLines[] = [
            'package_type' => PackageType::Set->value,
            'instrument_set_id' => '',
            'item_id' => '',
            'quantity' => 1,
        ];
    }

    public function removeCatalogLine(int $index): void
    {
        unset($this->catalogLines[$index]);
        $this->catalogLines = array_values($this->catalogLines);
    }

    /** Hapus satu foto dari daftar unggahan sebelum order dikirim (mis. foto ngeblur). */
    public function removePhoto(int $index): void
    {
        unset($this->photos[$index]);
        $this->photos = array_values($this->photos);
    }

    public function save(DeliveryOrderService $service): void
    {
        $this->authorize('create', DeliveryOrder::class);

        $unit = auth()->user()->unit;

        // IBS selalu dijemput — nilai dari klien diabaikan.
        if ($this->isIbs()) {
            $this->handover_method = HandoverMethod::CssdPickup->value;
        }

        $isPickup = $this->handover_method === HandoverMethod::CssdPickup->value;

        $data = $this->validate([
            'handover_method' => ['required', 'in:'.implode(',', array_keys(HandoverMethod::options()))],
            'courier_name' => [$isPickup ? 'nullable' : 'required', 'string', 'max:255'],
            'sent_at' => ['required', 'date'],
            'box_count' => ['required', 'integer', 'min:1', 'max:99'],
            'is_cito' => ['boolean'],
            'needed_at' => ['nullable', 'required_if:is_cito,true', 'date_format:H:i'],
            // Kalau dijemput, CSSD harus tahu persis harus datang ke mana.
            'pickup_location_id' => [$isPickup ? 'required' : 'nullable', 'string'],
            'new_location_name' => ['nullable', 'required_if:pickup_location_id,other', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'photos' => ['required', 'array', 'min:1'],
            'photos.*' => ['image', 'max:5120'],
            'catalogLines.*.package_type' => ['required', 'in:set,individual'],
            'catalogLines.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ] + $this->catalogLineRules(), [], [
            'handover_method' => 'cara serah alat',
            'courier_name' => 'nama petugas pengantar',
            'sent_at' => $isPickup ? 'jam siap dijemput' : 'tanggal/jam kirim',
            'box_count' => 'jumlah box',
            'needed_at' => 'jam dibutuhkan',
            'pickup_location_id' => 'lokasi penjemputan',
            'new_location_name' => 'nama lokasi baru',
            'photos' => 'foto kondisi alat',
            'photos.*' => 'foto',
            'catalogLines.*.quantity' => 'jumlah',
        ]);

        // Jangan percaya ID kiriman klien mentah-mentah — hanya paket milik unit
        // ini yang berstatus "sedang dipakai" dan belum ikut order lain yang sah.
        $submittedIds = array_unique(array_filter(array_column($this->declaredLines, 'package_id')));
        $declaredPackageIds = $submittedIds === [] ? [] : Package::where('origin_unit_id', $unit->id)
            ->where('status', PackageStatus::InUse)
            ->notDeclaredInPendingOrder()
            ->whereIn('id', $submittedIds)
            ->pluck('id')
            ->all();

        $declaredItems = collect($this->catalogLines)->map(fn (array $row) => [
            'package_type' => $row['package_type'],
            'instrument_set_id' => $row['package_type'] === PackageType::Set->value ? (int) $row['instrument_set_id'] : null,
            'item_id' => $row['package_type'] === PackageType::Individual->value ? (int) $row['item_id'] : null,
            'quantity' => (int) $row['quantity'],
        ])->all();

        if ($declaredPackageIds === [] && $declaredItems === []) {
            $this->addError('declaredLines', 'Deklarasikan minimal satu alat yang dikirim — dari paket yang sudah ditandai dipakai, atau dari katalog.');

            return;
        }

        // needed_at diisi sebagai jam saja — hari ini kalau jamnya belum lewat,
        // besok kalau sudah lewat, supaya selalu dalam 24 jam ke depan.
        if ($this->is_cito && $this->needed_at !== '') {
            $neededAt = now()->setTimeFromTimeString($this->needed_at);
            if ($neededAt->lessThanOrEqualTo(now())) {
                $neededAt->addDay();
            }
            $data['needed_at'] = $neededAt;
        } else {
            $data['needed_at'] = null;
        }

        if ($this->pickup_location_id === 'other') {
            $data['pickup_location'] = trim($this->new_location_name);
            PickupLocationRequest::create([
                'unit_id' => $unit->id,
                'name' => $data['pickup_location'],
                'requested_by_user_id' => auth()->id(),
                'status' => PickupLocationRequestStatus::Pending,
            ]);
        } elseif ($this->pickup_location_id !== '') {
            $data['pickup_location'] = PickupLocation::where('id', $this->pickup_location_id)
                ->where('unit_id', $unit->id)
                ->value('name');
        } else {
            $data['pickup_location'] = null;
        }

        unset($data['pickup_location_id'], $data['new_location_name'], $data['catalogLines']);

        $paths = [];
        foreach ($this->photos as $photo) {
            $paths[] = $photo->store('orders', 'public');
        }
        $data['photos'] = json_encode($paths);

        $order = $service->create(auth()->user(), $data, $declaredPackageIds, $declaredItems);

        $message = $isPickup
            ? "Order {$order->order_number} terkirim. Tim CSSD akan menjemput dan mendata alat di lokasi."
            : "Order {$order->order_number} terkirim. Antar alat ke CSSD — CSSD mendata isinya saat diterima.";

        if ($this->pickup_location_id === 'other') {
            $message .= ' Lokasi baru yang Anda tulis juga sudah diajukan ke Admin.';
        }

        session()->flash('status', $message);

        $this->redirectRoute('unit.orders.show', $order->id, navigate: true);
    }

    /** Kolom wajib di tiap baris katalog berbeda tergantung jenisnya. */
    private function catalogLineRules(): array
    {
        $rules = [];

        foreach ($this->catalogLines as $index => $row) {
            if (($row['package_type'] ?? null) === PackageType::Set->value) {
                $rules["catalogLines.{$index}.instrument_set_id"] = ['required', 'exists:instrument_sets,id'];
            } else {
                $rules["catalogLines.{$index}.item_id"] = ['required', 'exists:items,id'];
            }
        }

        return $rules;
    }

    public function render()
    {
        $unit = auth()->user()->unit;

        return view('livewire.unit.order-create', [
            'locationOptions' => $unit
                ? PickupLocation::active()->forUnit($unit->id)->orderBy('name')->get()
                : collect(),
            'isIbs' => $this->isIbs(),
            'handoverOptions' => HandoverMethod::options(),
            'isPickup' => $this->handover_method === HandoverMethod::CssdPickup->value,
            'setOptions' => InstrumentSet::active()->orderBy('name')->get(['id', 'code', 'name']),
            'itemOptions' => Item::active()->orderBy('name')->get(['id', 'code', 'name']),
            // Paket yang sudah ditandai dipakai dan belum ikut order lain yang menunggu pendataan.
            'heldPackages' => $unit
                ? Package::where('origin_unit_id', $unit->id)
                    ->where('status', PackageStatus::InUse)
                    ->notDeclaredInPendingOrder()
                    ->with(['instrumentSet.items', 'item', 'usageMarks'])
                    ->orderByDesc('status_changed_at')
                    ->get()
                : collect(),
        ]);
    }
}
