<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;   // ← 1. add this line with the other "use" lines

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// (any other commands you already have stay here, such as your Mailtrap "send-mail" one)

Schedule::command('stories:prune')->hourly();   // ← 2. add this line at the bottom