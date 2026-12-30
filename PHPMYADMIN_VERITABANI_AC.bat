@echo off
chcp 65001 >nul
title ESS - phpMyAdmin Veritabani Aciliyor...

REM MySQL (Port 3306) kapaliysa otomatik olarak arka planda baslat:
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

start "" "http://localhost/phpmyadmin/index.php?route=/database/structure&db=ess_eczane_db"
exit /b 0
