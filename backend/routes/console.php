<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('rides:expire-offers')->everyFiveSeconds()->withoutOverlapping();
// Idempotent per month, so running it hourly also catches up after downtime.
Schedule::command('billing:subscriptions')->hourly()->withoutOverlapping();
