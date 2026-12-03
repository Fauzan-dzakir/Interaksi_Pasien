<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dua tambahan untuk alur nyata CSSD RS Kemenkes (lihat docs/ALUR_SISTEM.md):
 *
 * 1. Cara serah alat kotor per order: diantar petugas unit ke CSSD, atau
 *    dijemput CSSD ke lokasi (IBS selalu dijemput). Kalau dijemput, nama
 *    pengantar dari unit tidak relevan — kolomnya dibuat boleh kosong.
 *    Order lama otomatis bernilai "diantar unit" (perilaku sebelumnya).
 *
 * 2. Deklarasi alat dari katalog (set/alat + jumlah) — untuk alat yang belum
 *    pernah beredar lewat sistem, mis. order pertama sebuah unit. Melengkapi
 *    deklarasi lewat paket yang sudah ditandai dipakai (delivery_order_declared_packages).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_orders', function (Blueprint $table) {
            $table->string('handover_method', 20)->default('unit_delivery')->after('submitted_by_user_id');
            $table->string('courier_name')->nullable()->change();
        });

        Schema::create('delivery_order_declared_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_order_id')->constrained()->cascadeOnDelete();
            $table->string('package_type', 20);
            $table->foreignId('instrument_set_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('item_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('quantity');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_order_declared_items');

        Schema::table('delivery_orders', function (Blueprint $table) {
            $table->dropColumn('handover_method');
        });
    }
};
