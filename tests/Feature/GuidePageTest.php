<?php

namespace Tests\Feature;

use App\Enums\DeliveryOrderStatus;
use App\Enums\PackageStatus;
use App\Models\User;
use App\Support\Glossary;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GuidePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    #[Test]
    public function setiap_status_paket_dan_order_punya_penjelasan_di_glosarium(): void
    {
        foreach (PackageStatus::cases() as $status) {
            $this->assertNotEmpty(Glossary::packageStatusNotes()[$status->value] ?? null, "Status paket {$status->value} belum dijelaskan di Glossary.");
        }
        foreach (DeliveryOrderStatus::cases() as $status) {
            $this->assertNotEmpty(Glossary::orderStatusNotes()[$status->value] ?? null, "Status order {$status->value} belum dijelaskan di Glossary.");
        }
    }

    #[Test]
    public function admin_melihat_panduan_semua_peran_dan_glosarium_lengkap(): void
    {
        $this->actingAs(User::firstWhere('email', 'admin@rskemenkes.test'))
            ->get('/panduan')
            ->assertOk()
            ->assertSee('Untuk Admin')
            ->assertSee('Untuk Petugas CSSD')
            ->assertSee('Untuk Unit / IBS', false)
            ->assertSee('Indikator biologi (BI)')
            ->assertSee('FEFO')
            ->assertSee(PackageStatus::AwaitingCycle->label())
            ->assertSee(DeliveryOrderStatus::HasIssue->label());
    }

    #[Test]
    public function unit_dan_cssd_hanya_melihat_panduan_perannya_sendiri(): void
    {
        $this->actingAs(User::firstWhere('email', 'igd@rskemenkes.test'))
            ->get('/panduan')
            ->assertOk()
            ->assertSee('Untuk Unit / IBS', false)
            ->assertSee('Recall')
            ->assertDontSee('Untuk Petugas CSSD')
            ->assertDontSee('Untuk Admin');

        $this->actingAs(User::firstWhere('email', 'cssd1@rskemenkes.test'))
            ->get('/panduan')
            ->assertOk()
            ->assertSee('Untuk Petugas CSSD')
            ->assertSee('Antre Siklus Mesin')
            ->assertDontSee('Untuk Unit / IBS', false)
            ->assertDontSee('Untuk Admin');
    }
}
