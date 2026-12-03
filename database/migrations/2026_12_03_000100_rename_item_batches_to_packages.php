<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Penyeragaman istilah: satu label lacak = "paket" (bukan "batch").
 *
 * Di dunia CSSD, "batch/load" berarti satu siklus mesin sterilisasi, jadi
 * kata itu dipakai untuk konsep lain. Migrasi ini HANYA mengganti nama
 * tabel & kolom — seluruh isi data dan foreign key tetap utuh. Aman
 * dijalankan di server yang sudah berisi data asli.
 *
 * Nama index/constraint lama (mis. item_batch_events_item_batch_id_foreign)
 * sengaja tidak diganti: tidak terlihat pengguna dan mengganti nama
 * constraint di MariaDB berarti drop + create ulang, yang lebih berisiko.
 */
return new class extends Migration
{
    /** @var array<string, string> tabel lama => tabel baru */
    private array $tables = [
        'item_batches' => 'packages',
        'item_batch_events' => 'package_events',
        'item_batch_supersessions' => 'package_supersessions',
        'item_batch_stage_checks' => 'package_stage_checks',
        'item_batch_usage_marks' => 'package_usage_marks',
        'delivery_order_declared_batches' => 'delivery_order_declared_packages',
    ];

    /** @var array<int, array{0: string, 1: string, 2: string}> [tabel baru, kolom lama, kolom baru] */
    private array $columns = [
        ['packages', 'batch_type', 'package_type'],
        ['package_events', 'item_batch_id', 'package_id'],
        ['package_supersessions', 'old_item_batch_id', 'old_package_id'],
        ['package_supersessions', 'new_item_batch_id', 'new_package_id'],
        ['package_stage_checks', 'item_batch_id', 'package_id'],
        ['package_usage_marks', 'item_batch_id', 'package_id'],
        ['pickup_items', 'item_batch_id', 'package_id'],
        ['delivery_order_declared_packages', 'item_batch_id', 'package_id'],
    ];

    public function up(): void
    {
        foreach ($this->tables as $old => $new) {
            Schema::rename($old, $new);
        }

        foreach ($this->columns as [$table, $from, $to]) {
            Schema::table($table, fn (Blueprint $t) => $t->renameColumn($from, $to));
        }

        // Notifikasi lama tersimpan dengan nama kelas & kunci data versi lama.
        DB::table('notifications')
            ->where('type', 'App\\Notifications\\ItemBatchIssueReported')
            ->update(['type' => 'App\\Notifications\\PackageIssueReported']);

        DB::table('notifications')
            ->where('data', 'like', '%"batch_id":%')
            ->update(['data' => DB::raw("REPLACE(data, '\"batch_id\":', '\"package_id\":')")]);
    }

    public function down(): void
    {
        DB::table('notifications')
            ->where('data', 'like', '%"package_id":%')
            ->update(['data' => DB::raw("REPLACE(data, '\"package_id\":', '\"batch_id\":')")]);

        DB::table('notifications')
            ->where('type', 'App\\Notifications\\PackageIssueReported')
            ->update(['type' => 'App\\Notifications\\ItemBatchIssueReported']);

        foreach (array_reverse($this->columns) as [$table, $from, $to]) {
            Schema::table($table, fn (Blueprint $t) => $t->renameColumn($to, $from));
        }

        foreach (array_reverse($this->tables, true) as $old => $new) {
            Schema::rename($new, $old);
        }
    }
};
