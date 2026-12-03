<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pembersihan harian: hanya file foto & notifikasi lama — jejak order/paket tidak
// pernah dihapus (lihat CleanupOldData). Butuh cron cPanel tiap menit:
//   php /home/<akun>/<folder-app>/artisan schedule:run >> /dev/null 2>&1
Schedule::command('cssd:cleanup-old-data')->dailyAt('02:00')->withoutOverlapping();
