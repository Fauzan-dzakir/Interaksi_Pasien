<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Perbaikan bug lama: di MariaDB/MySQL dengan explicit_defaults_for_timestamp=OFF
 * (bawaan MariaDB < 10.10, termasuk XAMPP & banyak hosting cPanel), kolom
 * TIMESTAMP NOT NULL pertama di tiap tabel otomatis diberi
 * "ON UPDATE CURRENT_TIMESTAMP". Akibatnya nilai seperti
 *   - delivery_orders.sent_at   (waktu kirim yang diisi unit)
 *   - pickups.dispatched_at     (waktu alat diantar CSSD)
 *   - packages.status_changed_at
 * tertimpa jam "sekarang" setiap barisnya di-update (mis. status order berubah),
 * sehingga antrean order (urut sent_at) dan riwayat waktu jadi salah.
 *
 * Migrasi ini hanya MENGHAPUS atribut ON UPDATE (nilai yang ada tidak diubah),
 * kecuali pickups.dispatched_at yang bisa dipulihkan persis: kolom itu selalu
 * diisi now() pada saat yang sama dengan created_at.
 *
 * delivery_orders.sent_at TIDAK dipulihkan otomatis — nilai aslinya diketik unit
 * dan tidak tersimpan di tempat lain.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $columns = DB::select(
            "SELECT TABLE_NAME AS t, COLUMN_NAME AS c, IS_NULLABLE AS n
               FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE()
                AND DATA_TYPE = 'timestamp'
                AND LOWER(EXTRA) LIKE '%on update%'
                AND COLUMN_NAME <> 'updated_at'"
        );

        foreach ($columns as $col) {
            $default = $col->n === 'YES' ? 'NULL DEFAULT NULL' : 'NOT NULL DEFAULT CURRENT_TIMESTAMP';
            DB::statement("ALTER TABLE `{$col->t}` MODIFY `{$col->c}` TIMESTAMP {$default}");
        }

        // Pemulihan pasti: dispatched_at tertimpa saat serah terima dikonfirmasi.
        DB::statement(
            'UPDATE pickups SET dispatched_at = created_at
              WHERE created_at IS NOT NULL AND dispatched_at <> created_at AND confirmed_at IS NOT NULL'
        );
    }

    public function down(): void
    {
        // Sengaja kosong: mengembalikan ON UPDATE berarti mengembalikan bug.
    }
};
