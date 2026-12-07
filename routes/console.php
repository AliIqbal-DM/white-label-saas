<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('impersonation:prune')->everyTenMinutes();
Schedule::command('impersonation:close-stale')->everyTenMinutes();
// Feeds the Horizon metrics graphs. Central only: it reads Horizon's Redis keys.
Schedule::command('horizon:snapshot')->everyFiveMinutes();
