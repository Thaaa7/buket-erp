@echo off
REM Menjalankan Buket ERP dan membukanya ke internet lewat ngrok.
cd /d "%~dp0"
set "PHP=php"
where php >nul 2>nul || set "PHP=C:\laragon\bin\php\php-8.4.27-1-Win32-vs17-x64\php.exe"
where ngrok >nul 2>nul || (echo ngrok belum terpasang. Pasang dulu: winget install ngrok -s msstore & pause & exit /b 1)
set "PORT=8077"
start "Buket ERP - server" cmd /k ""%PHP%" artisan serve --port=%PORT%"
timeout /t 3 /nobreak >nul
netstat -ano | findstr /R /C:":%PORT% .*LISTENING" >nul || (echo Server Buket ERP gagal jalan di port %PORT%. Lihat pesan di jendela server. & pause & exit /b 1)
start "Buket ERP - ngrok" cmd /k ngrok http %PORT%
echo Dua jendela terbuka. Salin alamat https://....ngrok-free.app dari jendela ngrok (baris Forwarding).
echo Tutup kedua jendela itu untuk menghentikan aplikasi.
pause
