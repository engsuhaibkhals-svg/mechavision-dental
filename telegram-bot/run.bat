@echo off
cd /d %~dp0
title Mechavision Dental - Telegram Bot
python --version >nul 2>&1
if errorlevel 1 (
  echo Python is not installed. Install it from https://www.python.org/downloads/
  echo Tick "Add Python to PATH" during setup, then run this file again.
  pause
  exit /b 1
)
python -m pip install -r requirements.txt
python bot.py
pause
