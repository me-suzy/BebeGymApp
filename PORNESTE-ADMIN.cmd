@echo off
cd /d "%~dp0"
set "PHP_EXE=php"
if exist "C:\xampp\php\php.exe" set "PHP_EXE=C:\xampp\php\php.exe"
echo Site: http://127.0.0.1:8881/
echo Administrare: http://127.0.0.1:8881/admin/
"%PHP_EXE%" -d upload_max_filesize=8M -d post_max_size=10M -S 127.0.0.1:8881 router.php
pause
