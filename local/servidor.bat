@echo off
rem Brother Fitness - servidor do painel na recepcao (http://localhost:8080)
cd /d "%~dp0..\.."
:loop
"%~dp0..\..\..\php\php.exe" -S 0.0.0.0:8080 -t . app\local\router.php >> app\logs\servidor.log 2>&1
ping -n 4 127.0.0.1 >nul
goto loop
