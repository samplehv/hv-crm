<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GuaranteeController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\AmcController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\QuickLogController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SavedViewController;
use App\Http\Controllers\TargetController;
use App\Http\Controllers\TaskController;
use Illuminate\Support\Facades\Route;

Route::view('/privacy', 'privacy')->name('privacy');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
});

Route::middleware('auth')->group(function () {
    Route::get('/login/code', [AuthController::class, 'showCode'])->name('login.code');
    Route::post('/login/code', [AuthController::class, 'verifyCode'])->middleware('throttle:login-code');
    Route::post('/login/code/resend', [AuthController::class, 'resendCode'])->middleware('throttle:login-code')->name('login.code.resend');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});

// Every app page: signed in, active, second step passed (admin/director), not idle.
// Each controller action also authorizes the specific record through a policy.
Route::middleware(['auth', 'crm', 'throttle:app'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    // Searches are POSTed so names, phones and emails never land in URLs or access logs (DPDP, F-8).
    Route::match(['get', 'post'], '/search', [SearchController::class, 'index'])->name('search');

    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('/projects/create', [ProjectController::class, 'create'])->name('projects.create');
    Route::post('/projects/bulk', [ProjectController::class, 'bulk'])->name('projects.bulk');
    Route::post('/projects/views', [SavedViewController::class, 'store'])->name('views.store');
    Route::delete('/projects/views/{savedView}', [SavedViewController::class, 'destroy'])->name('views.destroy');
    Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('/projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
    Route::get('/projects/{project}/peek', [ProjectController::class, 'peek'])->name('projects.peek');
    Route::get('/projects/{project}/edit', [ProjectController::class, 'edit'])->name('projects.edit');
    Route::put('/projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');
    Route::post('/projects/{project}/fields', [ProjectController::class, 'fields'])->name('projects.fields');
    Route::post('/projects/{project}/stage', [ProjectController::class, 'stage'])->name('projects.stage');
    Route::post('/projects/{project}/lost', [ProjectController::class, 'lost'])->name('projects.lost');
    Route::post('/projects/{project}/reopen', [ProjectController::class, 'reopen'])->name('projects.reopen');
    Route::post('/projects/{project}/activities', [ProjectController::class, 'logActivity'])->middleware('throttle:uploads')->name('projects.activities');
    Route::post('/projects/{project}/shares', [ProjectController::class, 'share'])->name('projects.share');
    Route::delete('/projects/{project}/shares/{share}', [ProjectController::class, 'unshare'])->name('projects.unshare');
    Route::post('/projects/{project}/documents', [DocumentController::class, 'store'])->middleware('throttle:uploads')->name('documents.store');
    Route::get('/documents/{document}', [DocumentController::class, 'download'])->name('documents.download');
    Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])->middleware('perm:super')->name('documents.destroy');
    Route::get('/documents/{document}/photo', [DocumentController::class, 'photo'])->name('documents.photo');
    Route::get('/targets', [TargetController::class, 'index'])->name('targets.index');
    Route::post('/targets', [TargetController::class, 'update'])->name('targets.update');
    Route::get('/log', [QuickLogController::class, 'create'])->name('log.create');
    Route::post('/log', [QuickLogController::class, 'store'])->middleware('throttle:uploads')->name('log.store');
    Route::get('/alerts', [AlertController::class, 'index'])->name('alerts.index');
    Route::post('/alerts/read-all', [AlertController::class, 'readAll'])->name('alerts.readAll');
    Route::post('/alerts/{alert}/open', [AlertController::class, 'open'])->name('alerts.open');
    Route::middleware('perm:import.data')->group(function () {
        Route::get('/import', [ImportController::class, 'index'])->name('import.index');
        Route::get('/import/template', [ImportController::class, 'template'])->name('import.template');
        Route::post('/import/preview', [ImportController::class, 'preview'])->middleware('throttle:uploads')->name('import.preview');
        Route::post('/import/commit', [ImportController::class, 'commit'])->middleware('throttle:uploads')->name('import.commit');
        Route::post('/import/cancel', [ImportController::class, 'cancel'])->name('import.cancel');
    });
    Route::post('/projects/{project}/guarantees', [GuaranteeController::class, 'store'])->name('guarantees.store');
    Route::post('/projects/{project}/quotes', [QuoteController::class, 'store'])->name('quotes.store');

    Route::get('/quotes/{quote}', [QuoteController::class, 'show'])->name('quotes.show');
    Route::put('/quotes/{quote}', [QuoteController::class, 'update'])->name('quotes.update');
    Route::post('/quotes/{quote}/submit', [QuoteController::class, 'submit'])->name('quotes.submit');
    Route::post('/quotes/{quote}/decide', [QuoteController::class, 'decide'])->name('quotes.decide');
    Route::post('/quotes/{quote}/sent', [QuoteController::class, 'markSent'])->name('quotes.sent');
    Route::get('/quotes/{quote}/print', [QuoteController::class, 'print'])->name('quotes.print');
    Route::get('/quotes/{quote}/pdf', [QuoteController::class, 'pdf'])->middleware('throttle:export')->name('quotes.pdf');
    Route::post('/quotes/{quote}/email', [QuoteController::class, 'email'])->middleware('throttle:quote-mail')->name('quotes.email');
    Route::get('/approvals', [QuoteController::class, 'approvals'])->name('approvals');
    Route::get('/price-list', [ProductController::class, 'index'])->name('products.index');
    Route::middleware('perm:catalogue.edit')->group(function () {
        Route::get('/price-list/create', [ProductController::class, 'create'])->name('products.create');
        Route::post('/price-list', [ProductController::class, 'store'])->name('products.store');
        Route::get('/price-list/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('/price-list/{product}', [ProductController::class, 'update'])->name('products.update');
    });

    Route::get('/amc', [AmcController::class, 'index'])->name('amc.index');
    Route::get('/amc/create', [AmcController::class, 'create'])->name('amc.create');
    Route::post('/amc', [AmcController::class, 'store'])->name('amc.store');
    Route::get('/amc/{amc}', [AmcController::class, 'show'])->name('amc.show');
    Route::get('/amc/{amc}/edit', [AmcController::class, 'edit'])->name('amc.edit');
    Route::put('/amc/{amc}', [AmcController::class, 'update'])->name('amc.update');
    Route::post('/amc/{amc}/renew', [AmcController::class, 'renew'])->name('amc.renew');
    Route::get('/service', [ServiceController::class, 'index'])->name('service.index');
    Route::get('/service/create', [ServiceController::class, 'create'])->name('service.create');
    Route::post('/service', [ServiceController::class, 'store'])->name('service.store');
    Route::get('/service/{ticket}', [ServiceController::class, 'show'])->name('service.show');
    Route::get('/service/{ticket}/edit', [ServiceController::class, 'edit'])->name('service.edit');
    Route::put('/service/{ticket}', [ServiceController::class, 'update'])->name('service.update');
    Route::post('/service/{ticket}/status', [ServiceController::class, 'status'])->name('service.status');

    Route::get('/guarantees', [GuaranteeController::class, 'index'])->name('guarantees.index');
    Route::put('/guarantees/{guarantee}', [GuaranteeController::class, 'update'])->name('guarantees.update');

    Route::get('/clients', [ClientController::class, 'index'])->name('clients.index');
    Route::get('/clients/create', [ClientController::class, 'create'])->name('clients.create');
    Route::post('/clients', [ClientController::class, 'store'])->name('clients.store');
    Route::get('/clients/{client}', [ClientController::class, 'show'])->name('clients.show');
    Route::get('/clients/{client}/edit', [ClientController::class, 'edit'])->name('clients.edit');
    Route::put('/clients/{client}', [ClientController::class, 'update'])->name('clients.update');

    Route::get('/contacts', [ContactController::class, 'index'])->name('contacts.index');
    Route::post('/contacts/search', [ContactController::class, 'index'])->name('contacts.search');
    Route::get('/contacts/create', [ContactController::class, 'create'])->name('contacts.create');
    Route::post('/contacts', [ContactController::class, 'store'])->name('contacts.store');
    Route::get('/contacts/{contact}', [ContactController::class, 'show'])->name('contacts.show');
    Route::get('/contacts/{contact}/edit', [ContactController::class, 'edit'])->name('contacts.edit');
    Route::put('/contacts/{contact}', [ContactController::class, 'update'])->name('contacts.update');
    Route::post('/contacts/{contact}/whatsapp-consent', [ContactController::class, 'whatsappConsent'])->name('contacts.whatsapp');
    Route::post('/contacts/{contact}/withdraw', [ContactController::class, 'withdraw'])->name('contacts.withdraw');
    Route::post('/contacts/{contact}/erase', [ContactController::class, 'erase'])->name('contacts.erase');

    Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
    Route::post('/tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::post('/tasks/{task}/toggle', [TaskController::class, 'toggle'])->name('tasks.toggle');

    Route::middleware('perm:reports.view')->group(function () {
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/week', [ReportController::class, 'week'])->name('reports.week');
        Route::get('/reports/win-loss', [ReportController::class, 'winloss'])->name('reports.winloss');
        Route::get('/reports/forecast', [ReportController::class, 'forecast'])->name('reports.forecast');
        Route::get('/reports/monthly', [ReportController::class, 'monthly'])->name('reports.monthly');
    });
    Route::post('/reports/export', [ReportController::class, 'export'])->middleware(['perm:export.data', 'throttle:export'])->name('reports.export');

    Route::middleware('perm:super')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/users', [Admin\UserController::class, 'index'])->name('users.index');
        Route::get('/users/create', [Admin\UserController::class, 'create'])->name('users.create');
        Route::post('/users', [Admin\UserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}/edit', [Admin\UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [Admin\UserController::class, 'update'])->name('users.update');
        Route::post('/users/{user}/password', [Admin\UserController::class, 'resetPassword'])->name('users.password');
        Route::post('/users/{user}/devices/clear', [Admin\UserController::class, 'clearDevices'])->name('users.devices');
        Route::get('/roles', [Admin\RoleController::class, 'index'])->name('roles.index');
        Route::put('/roles', [Admin\RoleController::class, 'update'])->name('roles.update');
        Route::get('/branches', [Admin\BranchController::class, 'index'])->name('branches.index');
        Route::post('/branches', [Admin\BranchController::class, 'store'])->name('branches.store');
        Route::get('/audit', [Admin\AuditController::class, 'index'])->name('audit.index');
        Route::get('/duplicates', [Admin\DuplicateController::class, 'index'])->name('duplicates.index');
        Route::get('/data-requests', [Admin\DataRequestController::class, 'index'])->name('data.index');
        Route::post('/data-requests', [Admin\DataRequestController::class, 'store'])->name('data.store');
        Route::post('/data-requests/export/{contact}', [Admin\DataRequestController::class, 'export'])->middleware('throttle:export')->name('data.export');
        Route::post('/data-requests/{dataRequest}/close', [Admin\DataRequestController::class, 'close'])->name('data.close');
    });
});
