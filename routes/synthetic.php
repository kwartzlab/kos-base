<?php

use App\Http\Controllers\SyntheticDataController;
use Illuminate\Support\Facades\Route;

/*
| The synthetic data tools: generate made-up lab history, and roll it back. Development only:
| routes/web.php loads this file only where App\DevSeed\SyntheticDataGuard's environment checks
| pass, and the synthetic-data middleware checks again on every request (and the permission).
*/

Route::middleware(['auth', 'synthetic-data'])->prefix('dev')->group(function () {
    Route::get('/generate', [SyntheticDataController::class, 'generate'])->name('synthetic.generate');
    Route::post('/generate', [SyntheticDataController::class, 'run'])->name('synthetic.run');
    Route::get('/rollback', [SyntheticDataController::class, 'rollback'])->name('synthetic.rollback');
    Route::post('/rollback', [SyntheticDataController::class, 'rollbackRun'])->name('synthetic.rollback.run');
});
