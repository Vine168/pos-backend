<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
| API versions. Never break v1 — add routes/api/v2.php when a breaking change is needed.
*/

Route::prefix('v1')
    ->name('api.v1.')
    ->group(base_path('routes/api/v1.php'));
