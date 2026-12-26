@echo off
REM PFAD: sicherung-start.bat  (Hauptordner von uschiWeb, neben sicherung.ps1)
REM Doppelklick zum Sichern oder Wiederherstellen

PowerShell -ExecutionPolicy Bypass -File "%~dp0sicherung.ps1"
