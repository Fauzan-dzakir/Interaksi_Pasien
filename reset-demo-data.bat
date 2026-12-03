@echo off
setlocal EnableExtensions
title SIM Alat CSSD - Reset Data Demo
cd /d "%~dp0"

set "XAMPP=C:\xampp"
set "PHP=%XAMPP%\php\php.exe"
set "MYSQL_BIN=%XAMPP%\mysql\bin"
set "APP_ENV=local"

echo ==========================================================
echo  PERINGATAN: semua data di database LOKAL (sim_cssd_local)
echo  akan DIHAPUS lalu diisi ulang dengan data demo.
echo  Database produksi tidak tersentuh (memakai .env.local).
echo ==========================================================
set /p "OK=Ketik YA untuk lanjut: "
if /i not "%OK%"=="YA" (echo Dibatalkan. & pause & exit /b 0)

"%MYSQL_BIN%\mysqladmin.exe" -uroot ping >nul 2>&1 || (echo [X] MariaDB belum jalan. Jalankan start-demo.bat dulu. & pause & exit /b 1)
"%PHP%" artisan migrate --force || (pause & exit /b 1)
"%PHP%" artisan db:seed --class=FinalSimulationSeeder --force || (pause & exit /b 1)
echo.
echo Selesai. Data demo sudah baru.
pause
