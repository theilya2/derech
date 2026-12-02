<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('rides:expire-offers')->everyFiveSeconds()->withoutOverlapping();
