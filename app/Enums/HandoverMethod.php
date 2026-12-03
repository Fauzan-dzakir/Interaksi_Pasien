<?php

namespace App\Enums;

/**
 * Cara alat kotor berpindah dari unit ke CSSD.
 *
 * Pendataan CSSD selalu dilakukan saat serah terima ini: di lokasi unit bila
 * dijemput, di CSSD bila diantar unit. Karena itu "sudah dijemput" sama dengan
 * "pendataan tersimpan" — tidak perlu status order terpisah.
 */
enum HandoverMethod: string
{
    /** Petugas unit membawa sendiri alat kotor ke CSSD. */
    case UnitDelivery = 'unit_delivery';

    /** Tim CSSD datang ke lokasi unit (IBS selalu memakai cara ini). */
    case CssdPickup = 'cssd_pickup';

    public function label(): string
    {
        return match ($this) {
            self::UnitDelivery => 'Diantar Petugas Unit',
            self::CssdPickup => 'Dijemput CSSD',
        };
    }

    /** Label status order selama alat belum didata, sesuai cara serahnya. */
    public function pendingLabel(): string
    {
        return match ($this) {
            self::UnitDelivery => 'Menunggu Diantar ke CSSD',
            self::CssdPickup => 'Menunggu Dijemput CSSD',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $m) => [$m->value => $m->label()])
            ->all();
    }
}
