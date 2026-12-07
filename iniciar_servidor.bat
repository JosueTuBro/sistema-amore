@echo off
title Servidor Local Sistema Web Amore (PHP 8.2 + MySQL)
echo =================================================================
echo   SISTEMA WEB AMORE - UAGRM FICCT
echo   Abriendo en: http://localhost:8080
echo   Presiona Ctrl + C para detener el servidor.
echo =================================================================
start http://localhost:8080
"C:\xampp\php\php.exe" -S localhost:8080 -t "%~dp0"
pause
