<?php

use App\Http\Controllers\Api\SuiteDemoController;
use App\Http\Controllers\Api\SuiteDirectoryController;
use App\Http\Controllers\Api\SuiteFeedController;
use App\Http\Controllers\Api\SuiteSummaryController;
use App\Http\Controllers\Api\SuiteTransferController;
use Illuminate\Support\Facades\Route;

// Stateless: no session, cookies or CSRF token. The caller authenticates with a bearer access token.
Route::get('/suite/summary', SuiteSummaryController::class)->name('suite.summary');
Route::get('/suite/feed', SuiteFeedController::class)->name('suite.feed');
Route::get('/suite/demo', [SuiteDemoController::class, 'show'])->name('suite.demo');
Route::post('/suite/demo', [SuiteDemoController::class, 'store']);
Route::delete('/suite/demo', [SuiteDemoController::class, 'destroy']);
Route::put('/suite/demo/links', [SuiteDemoController::class, 'links'])->name('suite.demo.links');
// Moving to another suite installation. The import takes a large body (see docker/apache.conf).
Route::get('/suite/export', [SuiteTransferController::class, 'export'])->name('suite.export');
Route::get('/suite/import', [SuiteTransferController::class, 'status'])->name('suite.import');
Route::post('/suite/import', [SuiteTransferController::class, 'import']);
// The customers, for the other suite apps to fill in their own forms and to ask the current details of.
Route::get('/suite/directory', SuiteDirectoryController::class)->name('suite.directory');
