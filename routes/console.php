<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('impersonation:prune')->everyTenMinutes();
Schedule::command('impersonation:close-stale')->everyTenMinutes();
