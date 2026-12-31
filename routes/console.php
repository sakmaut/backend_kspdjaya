<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('demo:cron')->dailyAt('00:05')->timezone('Asia/Jakarta');
Schedule::command('app:run-e-o-d')->dailyAt('04:00')->timezone('Asia/Jakarta');

// Running On First Month ListBan
Schedule::command('app:last-monthly-credit-insert')->hourly();
Schedule::command('app:monthly-run-sp')->monthlyOn(1, '03:00')->timezone('Asia/Jakarta');
Schedule::command('app:listan-service')->monthlyOn(1, '05:00')->timezone('Asia/Jakarta');
