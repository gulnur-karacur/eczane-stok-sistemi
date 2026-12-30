@echo off
chcp 65001 >nul
title ESS - Eczane Stok Otomasyon Sistemi Sunucusu
cd /d "%~dp0"

echo ======================================================================
echo   ESS - ECZANE STOK OTOMASYON SISTEMI BASLATILIYOR...
echo ======================================================================
echo.

REM 1. MySQL (Port 3306) acik degilse otomatik olarak arka planda baslat:
powershell -NoProfile -Command "$t = New-Object Net.Sockets.TcpClient; try { $t.Connect('127.0.0.1', 3306); $t.Close(); exit 0 } catch { exit 1 }"
if not %errorlevel%==0 (
    if exist "C:\wamp64\bin\mysql\mysql9.7.4\bin\mysqld.exe" (
        if exist "C:\wamp64\bin\mysql\mysql9.7.4\my_ess_runtime.ini" (
            echo [BILGI] MySQL Veritabani Sunucusu (Port 3306) baslatiliyor...
            powershell -NoProfile -Command "Start-Process -FilePath 'C:\wamp64\bin\mysql\mysql9.7.4\bin\mysqld.exe' -ArgumentList '--defaults-file=C:\wamp64\bin\mysql\mysql9.7.4\my_ess_runtime.ini' -WindowStyle Hidden"
            timeout /t 3 /nobreak >nul
        )
    )
)

REM 2. Apache (Port 80) aciksa dogrudan Apache uzerinden ac:
powershell -NoProfile -Command "$t = New-Object Net.Sockets.TcpClient; try { $t.Connect('127.0.0.1', 80); $t.Close(); exit 0 } catch { exit 1 }"
if %errorlevel%==0 (
    if exist "C:\xampp\htdocs\ESS_Eczane_Otomasyonu\index.php" (
        echo [BILGI] Apache Web Sunucusu ve MySQL aktif! Tarayicida aciliyor...
        start "" "http://localhost/ESS_Eczane_Otomasyonu/"
        exit /b 0
    )
)

REM 3. WampServer Apache (Port 8080) aciksa onun uzerinden ac:
powershell -NoProfile -Command "$t = New-Object Net.Sockets.TcpClient; try { $t.Connect('127.0.0.1', 8080); $t.Close(); exit 0 } catch { exit 1 }"
if %errorlevel%==0 (
    if exist "C:\wamp64\www\ESS_Eczane_Otomasyonu\index.php" (
        echo [BILGI] WampServer (Port 8080) aktif! Tarayicida aciliyor...
        start "" "http://localhost:8080/ESS_Eczane_Otomasyonu/"
        exit /b 0
    )
)

set "PHP_EXE="

if exist "C:\xampp\php\php.exe" (
    set "PHP_EXE=C:\xampp\php\php.exe"
) else if exist "C:\wamp64\bin\php\php8.2.36\php.exe" (
    set "PHP_EXE=C:\wamp64\bin\php\php8.2.36\php.exe"
) else if exist "C:\wamp64\bin\php\php8.3.37\php.exe" (
    set "PHP_EXE=C:\wamp64\bin\php\php8.3.37\php.exe"
) else (
    where php >nul 2>nul
    if %errorlevel%==0 (
        set "PHP_EXE=php"
    )
)

if "%PHP_EXE%"=="" (
    echo [HATA] Bilgisayarinizda PHP bulunamadi!
    pause
    exit /b 1
)

echo [BILGI] Kullanilan PHP: %PHP_EXE%
echo [BILGI] Adres: http://localhost:8090
echo [BILGI] Durdurmak icin bu pencereyi kapatabilirsiniz.
echo.

start "" "http://localhost:8090"
"%PHP_EXE%" -S localhost:8090
pause
