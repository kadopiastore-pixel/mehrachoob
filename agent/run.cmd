@echo off
rem Runs one agent job and appends its output to agent\data\logs\<job>.log
rem Usage: run.cmd ingest | nightly | report | bot --loop
cd /d "%~dp0.."
if not exist "agent\data\logs" mkdir "agent\data\logs"
echo ==== %date% %time% ==== >> "agent\data\logs\%1.log"
"tools\php\php.exe" "agent\%1.php" %2 %3 >> "agent\data\logs\%1.log" 2>&1
