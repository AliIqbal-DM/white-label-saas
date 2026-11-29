<?php

return [

    /*
    | A live impersonation older than this is ended on the next tenant
    | request. impersonation:close-stale waits another 10 minutes before
    | it closes a row the browser never came back to finish.
    */

    'max_minutes' => 60,

];
