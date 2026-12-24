@echo off
cd /d "%~dp0"
if not exist ".venv\Scripts\python.exe" (
    echo [ERROR] Virtualenv belum dibuat di scripts\ktp-ocr\.venv
    pause
    exit /b 1
)
echo Menjalankan layanan lokal KTP & ONT OCR di http://127.0.0.1:8765 ...
".venv\Scripts\python.exe" server.py
