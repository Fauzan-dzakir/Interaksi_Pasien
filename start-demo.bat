@echo off
setlocal EnableExtensions
title SIM Alat CSSD - Demo Lokal
cd /d "%~dp0"

rem ==========================================================
rem  Menyalakan semua yang dibutuhkan untuk demo lokal:
rem  MariaDB (XAMPP) -> database -> migrasi -> data demo -> web
rem  Klik dua kali file ini. Tutup jendela ini untuk mematikan web.
rem ==========================================================

set "XAMPP=C:\xampp"
set "PHP=%XAMPP%\php\php.exe"
set "MYSQL_BIN=%XAMPP%\mysql\bin"
set "DB=sim_cssd_local"
set "PORT=8000"
rem Membuat Laravel memakai .env.local (DB lokal), BUKAN .env produksi.
set "APP_ENV=local"

if not exist "%PHP%" (
    echo [X] PHP tidak ditemukan di %PHP%. Pastikan XAMPP terpasang di %XAMPP%.
    pause & exit /b 1
)
if not exist ".env.local" (
    echo [X] File .env.local tidak ada. Salin .env lalu ubah DB_DATABASE=%DB%, DB_USERNAME=root, DB_PASSWORD= kosong, APP_ENV=local.
    pause & exit /b 1
)

echo [1/5] Cek MariaDB...
"%MYSQL_BIN%\mysqladmin.exe" -uroot ping >nul 2>&1
if not errorlevel 1 goto dbup
echo       MariaDB belum jalan, menyalakan...
start "MariaDB - jangan ditutup selama demo" /min "%MYSQL_BIN%\mysqld.exe" --defaults-file="%MYSQL_BIN%\my.ini" --standalone
for /l %%i in (1,1,30) do (
    "%MYSQL_BIN%\mysqladmin.exe" -uroot ping >nul 2>&1 && goto dbup
    timeout /t 1 /nobreak >nul
)
echo [X] MariaDB gagal menyala. Coba Start MySQL lewat XAMPP Control Panel, lalu jalankan file ini lagi.
pause & exit /b 1
:dbup
echo       MariaDB OK.

echo [2/5] Menyiapkan database %DB%...
"%MYSQL_BIN%\mysql.exe" -uroot -e "CREATE DATABASE IF NOT EXISTS %DB% CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" || (pause & exit /b 1)

echo [3/5] Menjalankan migrasi...
"%PHP%" artisan migrate --force || (echo [X] Migrasi gagal. & pause & exit /b 1)

echo [4/5] Cek data demo...
set "USERS=0"
for /f %%c in ('%MYSQL_BIN%\mysql.exe -uroot -N -e "select count(*) from %DB%.users"') do set "USERS=%%c"
if "%USERS%"=="0" (
    echo       Database kosong, mengisi data demo ^(1-2 menit^)...
    "%PHP%" artisan db:seed --class=FinalSimulationSeeder --force || (pause & exit /b 1)
) else (
    echo       Data sudah ada ^(%USERS% pengguna^). Untuk mengulang data demo: reset-demo-data.bat
)
if not exist "public\storage" "%PHP%" artisan storage:link >nul

echo [5/5] Menyalakan web di http://127.0.0.1:%PORT%
echo.
echo   Akun demo ^(password semua: password^)
echo     Admin      : admin@rskemenkes.test
echo     CSSD       : cssd1@rskemenkes.test  /  cssd2@rskemenkes.test
echo     IBS        : ibs@rskemenkes.test
echo     IGD / ICU  : igd@rskemenkes.test  /  icu@rskemenkes.test
echo.
echo   Tutup jendela ini untuk mematikan web. MariaDB tetap jalan di jendelanya sendiri.
echo.
start "" "http://127.0.0.1:%PORT%"
"%PHP%" artisan serve --host=127.0.0.1 --port=%PORT%
