@echo off
title mLITE - Auto-Send SATUSEHAT
cd /d "%~dp0"
echo Menjalankan Auto-Send SATUSEHAT...
"D:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\php.exe" cron_satusehat.php %*
