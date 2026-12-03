<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sterilisasi sesuai alur nyata (docs/ALUR_SISTEM.md bagian 5):
 *
 * - Metode default per SET (sebelumnya hanya per alat, sehingga set selalu
 *   dianggap Autoclave). Petugas tetap boleh mengganti metode per paket.
 * - Mesin sterilisasi + SIKLUS MESIN (satu kali mesin jalan, berisi banyak
 *   paket). Isinya mengikuti lembar pencatatan manual CSSD; catatan siklus
 *   bisa dikoreksi Admin. Bila indikator satu siklus gagal, paket yang ikut
 *   di siklus itu bisa langsung ditelusuri dan ditarik (recall).
 * - Tanggal steril SEBENARNYA per paket (saat masuk mesin), dasar perhitungan
 *   kedaluwarsa — bukan lagi diasumsikan hari itu juga.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('instrument_sets', function (Blueprint $table) {
            $table->string('sterilization_method', 32)->nullable()->after('name');
        });

        Schema::create('sterilizers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('method', 32);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('sterilization_cycles', function (Blueprint $table) {
            $table->id();
            $table->string('cycle_number', 32)->unique();
            $table->foreignId('sterilizer_id')->constrained()->restrictOnDelete();
            $table->string('method', 32);
            $table->foreignId('operator_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->decimal('temperature_c', 5, 1)->nullable();
            $table->decimal('pressure_bar', 5, 2)->nullable();
            $table->unsignedSmallInteger('exposure_minutes')->nullable();
            $table->boolean('chemical_indicator_pass')->nullable();
            $table->boolean('biological_indicator_pass')->nullable();
            $table->string('result', 16)->default('running')->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('packages', function (Blueprint $table) {
            $table->foreignId('sterilization_cycle_id')->nullable()->after('sterilization_method')
                ->constrained('sterilization_cycles')->nullOnDelete();
            $table->timestamp('sterilized_at')->nullable()->after('sterilization_cycle_id');
        });

        // Mesin awal supaya fitur langsung bisa dipakai tanpa terminal.
        // Admin bisa mengganti nama/menambah/menonaktifkan lewat menu Mesin Sterilisasi.
        $now = now();
        DB::table('sterilizers')->insert([
            ['name' => 'Autoclave 1', 'method' => 'autoclave', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Plasma H2O2', 'method' => 'plasma', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Etilen Oksida (EO)', 'method' => 'gas', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sterilization_cycle_id');
            $table->dropColumn('sterilized_at');
        });

        Schema::dropIfExists('sterilization_cycles');
        Schema::dropIfExists('sterilizers');

        Schema::table('instrument_sets', function (Blueprint $table) {
            $table->dropColumn('sterilization_method');
        });
    }
};
