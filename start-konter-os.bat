@echo off
setlocal
title KONTER OS Launcher
cd /d "%~dp0"

echo ==================================================
echo   KONTER OS - Menjalankan Infrastruktur ^& Aplikasi
echo ==================================================
echo.

powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\start-dev.ps1" %*
set "EXIT_CODE=%ERRORLEVEL%"

if not "%EXIT_CODE%"=="0" (
    echo.
    echo [GAGAL] Launcher berhenti dengan kode %EXIT_CODE%.
    pause
    exit /b %EXIT_CODE%
)

endlocal
