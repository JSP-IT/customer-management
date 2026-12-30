<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\BackchannelLogoutController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\OidcController;
use App\Http\Controllers\Auth\SetupController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerRecordsController;
use App\Http\Controllers\CustomerReferenceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DuplicateController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ProjectReferenceController;
use App\Http\Controllers\SuiteBarController;
use Illuminate\Support\Facades\Route;

Route::post('/locale/{locale}', LocaleController::class)->name('locale')->whereIn('locale', ['fi', 'en']);

// Single sign-on (see config/oidc.php). Both answer 404 while it is off.
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/auth/oidc/login', [OidcController::class, 'login'])->name('oidc.login');
    Route::get('/auth/oidc/callback', [OidcController::class, 'callback'])->name('oidc.callback');
});
// The provider's server calls this: no session, cookies or CSRF token, and no limit by address, which is the same for everybody.
Route::post('/auth/oidc/backchannel-logout', BackchannelLogoutController::class)->name('oidc.backchannel-logout')->withoutMiddleware('web');

// The suite bar for the page's script (see App\Suite\SuiteBar). Signed out, both answer 204 instead of a redirect.
Route::get('/suite-bar', [SuiteBarController::class, 'show'])->name('suite-bar');
Route::post('/suite-bar/messages/{id}/dismiss', [SuiteBarController::class, 'dismiss'])->name('suite-bar.dismiss')
    ->where('id', '[1-9][0-9]{0,17}')->middleware('throttle:30,1');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
    Route::get('/setup', [SetupController::class, 'show'])->name('setup');
    Route::post('/setup', [SetupController::class, 'store'])->middleware('throttle:setup');
});

Route::middleware(['auth', 'auth.session', 'active'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/', DashboardController::class)->name('dashboard');

    // Editors and administrators change the customers; before "/customers/{customer}", so that "create" is not an id.
    Route::middleware('can:edit')->group(function () {
        Route::get('/customers/export', [CustomerController::class, 'export'])->name('customers.export');
        Route::resource('customers', CustomerController::class)->only(['create', 'store', 'edit', 'update']);
        Route::post('/customers/{customer}/archive', [CustomerController::class, 'archive'])->name('customers.archive');
        Route::post('/customers/{customer}/restore', [CustomerController::class, 'restore'])->name('customers.restore');
        Route::scopeBindings()->group(function () {
            Route::resource('customers.contacts', ContactController::class)->except(['index', 'show']);
            Route::resource('customers.activities', ActivityController::class)->only(['store', 'edit', 'update', 'destroy']);
            Route::resource('customers.references', CustomerReferenceController::class)->only(['store', 'destroy']);
        });

        Route::get('/duplicates', [DuplicateController::class, 'index'])->name('duplicates');
        Route::get('/customers/{customer}/merge/{other}', [DuplicateController::class, 'compare'])->name('duplicates.compare');
        Route::post('/customers/{customer}/merge/{other}', [DuplicateController::class, 'merge'])->name('duplicates.merge');
        Route::post('/customers/{customer}/different/{other}', [DuplicateController::class, 'different'])->name('duplicates.different');

        Route::controller(ImportController::class)->prefix('/imports')->name('imports.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::middleware('throttle:30,1')->group(function () {
                Route::post('/csv', 'csv')->name('csv');
                Route::post('/file', 'file')->name('file');
                // The directories of other suite apps (SUITE_DIRECTORY_URLS); both answer 404 while that is off.
                Route::get('/directory', 'directory')->name('directory');
                Route::post('/directory', 'choose')->name('choose');
            });
            Route::get('/{import}', 'show')->name('show');
            Route::put('/{import}/columns', 'columns')->name('columns');
            Route::put('/{import}/rows', 'rows')->name('rows');
            Route::get('/{import}/confirm', 'confirm')->name('confirm');
            Route::post('/{import}/run', 'run')->name('run');
            Route::delete('/{import}', 'destroy')->name('destroy');
        });
    });

    Route::resource('customers', CustomerController::class)->only(['index', 'show']);
    // The records of other suite apps (SUITE_CUSTOMER_RECORDS_URLS); answers 404 while that is off.
    Route::get('/customers/{customer}/records', CustomerRecordsController::class)->name('customers.records')->middleware('throttle:60,1');
    Route::get('/project-references', [ProjectReferenceController::class, 'show'])->name('project-references');
    Route::post('/project-references', [ProjectReferenceController::class, 'download'])->name('project-references.download');

    Route::get('/account', [AccountController::class, 'edit'])->name('account');
    Route::put('/account', [AccountController::class, 'update'])->name('account.update');
    Route::put('/account/password', [AccountController::class, 'password'])->name('account.password');

    Route::middleware('can:admin')->group(function () {
        Route::get('/customers/{customer}/delete', [CustomerController::class, 'confirmDelete'])->name('customers.confirm-delete');
        Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
    });
    Route::middleware('can:admin')->prefix('/admin')->group(function () {
        Route::resource('categories', CategoryController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::get('/settings', [SettingsController::class, 'edit'])->name('settings');
        Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::get('/audit', AuditController::class)->name('audit');
    });
});
