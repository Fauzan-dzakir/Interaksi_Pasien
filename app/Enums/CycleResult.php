<?php

namespace App\Enums;

/** Hasil satu siklus mesin sterilisasi. */
enum CycleResult: string
{
    /** Mesin sedang jalan / paket masih bisa dimasukkan. */
    case Running = 'running';

    /** Semua indikator lolos — paket siklus ini boleh lanjut ke cek label steril. */
    case Passed = 'passed';

    /** Ada indikator gagal — paket siklus ini ditarik untuk dikemas & disterilkan ulang. */
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Running => 'Berjalan',
            self::Passed => 'Lolos',
            self::Failed => 'Gagal (Recall)',
        };
    }

    public function colorClasses(): string
    {
        return match ($this) {
            self::Running => 'bg-sky-50 text-sky-700 ring-sky-200',
            self::Passed => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
            self::Failed => 'bg-red-50 text-red-700 ring-red-200',
        };
    }
}
