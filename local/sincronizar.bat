@echo off
rem Brother Fitness - sincronizacao com a nuvem e leitor facial
cd /d "%~dp0.."
if not exist logs mkdir logs
:loop
"%~dp0..\..\..\php\php.exe" worker.php >> logs\worker-saida.log 2>&1
ping -n 6 127.0.0.1 >nul
goto loop
