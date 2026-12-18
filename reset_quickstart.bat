@echo off
echo =================================================================
echo   REINICIANDO BASE DE DATOS Y ENTORNO SICM (QUICK START)
echo =================================================================
wsl docker exec salud_sicm_app php /var/www/html/scripts/reset_quickstart.php
echo.
pause
