<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('attendance:detect-anomalies')->dailyAt('02:00');
Schedule::command('reports:monthly')->monthlyOn(1, '03:00');
