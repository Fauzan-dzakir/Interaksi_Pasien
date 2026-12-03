<?php

namespace App\Services;

use App\Enums\PackageType;
use App\Enums\DeliveryOrderStatus;
use App\Enums\HandoverMethod;
use App\Enums\ScanInputMethod;
use App\Enums\PackageStatus;
use App\Enums\ZoneBucket;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderEvent;
use App\Models\DeliveryOrderLine;
use App\Models\DeliveryOrderLineItemCheck;
use App\Models\Package;
use App\Models\User;
use App\Notifications\IntakeRecorded;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class DeliveryOrderService
{
    public function __construct(
        private readonly DocumentNumberGenerator $numbers,
        private readonly PublicCodeGenerator $codes,
        private readonly PackageTransitionService $transitions,
    ) {}

    /**
     * Unit membuat tiket pengiriman beserta DEKLARASI isinya: paket yang sudah
     * ditandai dipakai ($declaredPackageIds) dan/atau alat dari katalog
     * ($declaredItems, untuk alat yang belum punya paket di sistem). Deklarasi
     * hanya pembanding — hitung fisik resmi tetap oleh CSSD lewat recordIntake().
     *
     * @param  array<int, int>  $declaredPackageIds
     * @param  array<int, array{package_type: string, instrument_set_id: ?int, item_id: ?int, quantity: int}>  $declaredItems
     */
    public function create(User $submitter, array $attributes, array $declaredPackageIds = [], array $declaredItems = []): DeliveryOrder
    {
        return DB::transaction(function () use ($submitter, $attributes, $declaredPackageIds, $declaredItems) {
            $method = HandoverMethod::from($attributes['handover_method'] ?? HandoverMethod::UnitDelivery->value);

            $order = DeliveryOrder::create([
                'order_number' => $this->numbers->deliveryOrder(),
                'origin_unit_id' => $submitter->unit_id,
                'submitted_by_user_id' => $submitter->id,
                'handover_method' => $method,
                'courier_name' => $method === HandoverMethod::UnitDelivery ? ($attributes['courier_name'] ?? null) : null,
                'sent_at' => $attributes['sent_at'],
                'box_count' => $attributes['box_count'],
                'is_cito' => $attributes['is_cito'] ?? false,
                'needed_at' => $attributes['needed_at'] ?? null,
                'pickup_location' => $attributes['pickup_location'] ?? null,
                'notes' => $attributes['notes'] ?? null,
                'photos' => $attributes['photos'] ?? null,
                'status' => DeliveryOrderStatus::PendingCssdIntake,
            ]);

            $order->declaredPackages()->attach($declaredPackageIds);

            foreach ($declaredItems as $row) {
                $order->declaredItems()->create([
                    'package_type' => $row['package_type'],
                    'instrument_set_id' => $row['package_type'] === PackageType::Set->value ? $row['instrument_set_id'] : null,
                    'item_id' => $row['package_type'] === PackageType::Individual->value ? $row['item_id'] : null,
                    'quantity' => $row['quantity'],
                ]);
            }

            $this->recordEvent($order, null, DeliveryOrderStatus::PendingCssdIntake, $submitter, "Order dibuat oleh unit ({$method->label()}).");

            return $order;
        });
    }

    /**
     * CSSD menyimpan hasil pendataan fisik ("Simpan Pendataan").
     *
     * Dari tiap baris pendataan dibuatkan paket beserta label QR-nya: qty N pada
     * baris manapun (Per Set maupun Per Barang) menghasilkan N paket terpisah,
     * masing-masing dengan QR sendiri — supaya tiap unit fisik alat bisa
     * dilacak/discan sendiri-sendiri (mis. dari 2 selang yang sama, cuma 1 yang
     * dipakai unit, sisanya tetap tercatat belum dipakai).
     *
     * @param  array<int, array{line_type: string, instrument_set_id: ?int, item_id: ?int, quantity: int, notes: ?string}>  $lines
     */
    public function recordIntake(DeliveryOrder $order, User $staff, array $lines): DeliveryOrder
    {
        return DB::transaction(function () use ($order, $staff, $lines) {
            $now = now();

            foreach ($lines as $row) {
                $type = PackageType::from($row['line_type']);

                $line = DeliveryOrderLine::create([
                    'delivery_order_id' => $order->id,
                    'line_type' => $type,
                    'instrument_set_id' => $type === PackageType::Set ? $row['instrument_set_id'] : null,
                    'item_id' => $type === PackageType::Individual ? $row['item_id'] : null,
                    'quantity' => $row['quantity'],
                    'notes' => $row['notes'] ?? null,
                    'recorded_by_user_id' => $staff->id,
                    'recorded_at' => $now,
                ]);

                if ($type === PackageType::Set && ! empty($row['set_checks'])) {
                    foreach ($row['set_checks'] as $check) {
                        DeliveryOrderLineItemCheck::create([
                            'delivery_order_line_id' => $line->id,
                            'item_id' => $check['item_id'],
                            'is_present' => (bool) ($check['is_present'] ?? true),
                            'note' => ($check['note'] ?? '') !== '' ? $check['note'] : null,
                        ]);
                    }
                }

                $packageCount = (int) $row['quantity'];
                $perPackageQty = 1;

                for ($i = 0; $i < $packageCount; $i++) {
                    $package = Package::create([
                        'public_code' => $this->codes->generate(),
                        'package_type' => $type,
                        'instrument_set_id' => $line->instrument_set_id,
                        'item_id' => $line->item_id,
                        'quantity' => $perPackageQty,
                        'status' => PackageStatus::ReturnedDirty,
                        'status_changed_at' => $now,
                        'origin_unit_id' => $order->origin_unit_id,
                        'current_delivery_order_id' => $order->id,
                        'delivery_order_line_id' => $line->id,
                    ]);

                    $this->transitions->recordCreation($package, $staff, 'Didata saat penerimaan alat kotor.');
                }
            }

            $this->closeDeclaredPackages($order, $staff);

            $from = $order->status;

            $order->update([
                'status' => DeliveryOrderStatus::IntakeRecorded,
                'intake_recorded_at' => $now,
                'intake_recorded_by_user_id' => $staff->id,
            ]);

            $this->recordEvent($order, $from, DeliveryOrderStatus::IntakeRecorded, $staff, 'Pendataan alat disimpan.');

            $this->notifyUnit($order);

            return $order->refresh();
        });
    }

    public function cancel(DeliveryOrder $order, User $actor, string $reason): DeliveryOrder
    {
        return DB::transaction(function () use ($order, $actor, $reason) {
            $from = $order->status;
            $order->update(['status' => DeliveryOrderStatus::Cancelled]);
            $this->recordEvent($order, $from, DeliveryOrderStatus::Cancelled, $actor, $reason);

            return $order->refresh();
        });
    }

    /**
     * Menyelaraskan status order dengan kondisi paket di dalamnya.
     * Dipanggil setiap kali ada paket yang berpindah tahap.
     */
    public function syncStatus(DeliveryOrder $order, ?User $actor = null): void
    {
        if (! $order->status->isOpen()) {
            return;
        }

        $packages = $order->packages()->get();

        if ($packages->isEmpty()) {
            return;
        }

        // Ada alat yang dinyatakan hilang/rusak (Koreksi Admin) — order TIDAK boleh
        // terlihat "Sedang Diproses"/"Selesai" seolah semua baik-baik saja. Ini prioritas
        // TERTINGGI: tetap ditandai walau alat lain di order yang sama sudah normal selesai,
        // supaya staf tahu order ini masih butuh tindak lanjut.
        $hasIssue = $packages->contains(
            fn (Package $b) => in_array($b->status, [PackageStatus::Lost, PackageStatus::Retired], true)
        );

        $allReturned = $packages->every(
            fn (Package $b) => in_array($b->status, [
                PackageStatus::PickedUp,
                PackageStatus::InUse,
                PackageStatus::Returned,
                PackageStatus::Superseded,
                PackageStatus::Lost,
                PackageStatus::Retired,
            ], true)
        );

        // Sudah keluar dari zona kotor/bersih (tersimpan, siap diambil, atau malah
        // sudah diambil) — dari sisi CSSD pekerjaan cuci/sterilisasinya tuntas,
        // tinggal menunggu unit mengambil. Tanpa tingkatan ini, order akan terus
        // berlabel "Sedang Diproses" walau CSSD sudah tidak mengerjakan apa-apa lagi.
        $doneProcessing = $packages->every(
            fn (Package $b) => ! in_array($b->zone(), [ZoneBucket::Dirty, ZoneBucket::Clean], true)
        );

        $target = match (true) {
            $hasIssue => DeliveryOrderStatus::HasIssue,
            $allReturned => DeliveryOrderStatus::Completed,
            $doneProcessing => DeliveryOrderStatus::ReadyForDistribution,
            default => DeliveryOrderStatus::Processing,
        };

        if ($order->status === $target) {
            return;
        }

        $from = $order->status;
        $order->update(['status' => $target]);

        $this->recordEvent($order, $from, $target, $actor, match ($target) {
            DeliveryOrderStatus::HasIssue => 'Ada alat pada order ini yang dinyatakan hilang/rusak — perlu tindak lanjut.',
            DeliveryOrderStatus::Completed => 'Seluruh alat sudah kembali ke unit.',
            DeliveryOrderStatus::ReadyForDistribution => 'CSSD selesai memproses seluruh alat, siap didistribusikan.',
            default => 'Alat mulai diproses di CSSD.',
        });
    }

    /**
     * Paket lama yang dideklarasikan unit sudah dikirim balik secara fisik dan
     * baru saja didata ulang sebagai paket baru — tutup siklusnya ("Dikirim
     * Balik ke CSSD") supaya tidak tertahan "Sedang Dipakai" selamanya dan tidak
     * bisa dideklarasikan lagi di order berikutnya.
     */
    private function closeDeclaredPackages(DeliveryOrder $order, User $staff): void
    {
        $declared = $order->declaredPackages()
            ->whereIn('status', [PackageStatus::PickedUp, PackageStatus::InUse])
            ->get();

        foreach ($declared as $package) {
            $this->transitions->transition(
                $package,
                PackageStatus::Returned,
                $staff,
                ScanInputMethod::Manual,
                'Pendataan CSSD',
                "Dikirim balik lewat {$order->order_number} dan didata ulang sebagai paket baru.",
            );
        }
    }

    private function notifyUnit(DeliveryOrder $order): void
    {
        $recipients = User::active()
            ->where('unit_id', $order->origin_unit_id)
            ->get();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new IntakeRecorded($order));
        }
    }

    private function recordEvent(
        DeliveryOrder $order,
        ?DeliveryOrderStatus $from,
        DeliveryOrderStatus $to,
        ?User $actor,
        ?string $note,
    ): void {
        DeliveryOrderEvent::create([
            'delivery_order_id' => $order->id,
            'from_status' => $from,
            'to_status' => $to,
            'actor_user_id' => $actor?->id,
            'note' => $note,
            'occurred_at' => now(),
        ]);
    }
}
