<?php

namespace App\Enums;

enum DeliveryMethod: string
{
    /**
     * Unit datang mengambil sendiri ke CSSD. TIDAK lagi ditawarkan di form —
     * sesuai alur nyata semua paket steril diantar CSSD. Tetap ada supaya
     * riwayat serah terima lama masih terbaca.
     */
    case UnitPickup = 'unit_pickup';

    /** CSSD mengantar langsung ke unit ("Dikirim Langsung" pada alur). */
    case DirectDelivery = 'direct_delivery';

    public function label(): string
    {
        return match ($this) {
            self::UnitPickup => 'Diambil Unit',
            self::DirectDelivery => 'Diantar CSSD',
        };
    }

    /** Pilihan yang ditawarkan di form Distribusi (alur nyata: selalu diantar CSSD). */
    public static function selectableOptions(): array
    {
        return [self::DirectDelivery->value => self::DirectDelivery->label()];
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $m) => [$m->value => $m->label()])
            ->all();
    }
}
