<?php

namespace App\Exceptions;

use App\Enums\PackageStatus;
use RuntimeException;

/**
 * Dilempar saat scan mencoba memindahkan paket ke tahap yang tidak sah,
 * mis. alat yang masih di zona kotor discan di stasiun cek label steril.
 * Kegagalan seperti ini WAJIB terlihat jelas oleh petugas — jangan didiamkan.
 */
class InvalidTransitionException extends RuntimeException
{
    public function __construct(
        public readonly PackageStatus $from,
        public readonly PackageStatus $to,
        public readonly string $publicCode,
    ) {
        parent::__construct(sprintf(
            'Alat %s berstatus "%s" — tidak bisa langsung dipindah ke "%s".',
            $publicCode,
            $from->label(),
            $to->label(),
        ));
    }
}
