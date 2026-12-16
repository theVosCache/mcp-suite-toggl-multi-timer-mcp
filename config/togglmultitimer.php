<?php

declare(strict_types=1);

return [

    // Toggl Track's API. Tests point it at a fake Toggl; a user leaves it alone.
    'toggl_url' => env('TOGGLMULTITIMER_TOGGL_URL') ?: 'https://api.track.toggl.com/api/v9',

];
