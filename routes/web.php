<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\MasterController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\FatwaController;
use App\Http\Controllers\FatwaAdminController;
use App\Http\Controllers\BulkImportController;
use App\Http\Controllers\PaymentController;

use App\Http\Controllers\ConsultancyController;
use App\Http\Controllers\ConsultancyRecycleBinController;
use App\Http\Controllers\RecordController;
use App\Http\Controllers\NikahRecycleBinController;
use App\Http\Controllers\DivorceController;
use App\Http\Controllers\DivorceRecycleBinController;
use App\Http\Controllers\InheritanceController;
use App\Http\Controllers\InheritanceRecycleBinController;
use App\Http\Controllers\ConvertController;
use App\Http\Controllers\ConvertRecycleBinController;
use App\Http\Controllers\GuardianshipController;
use App\Http\Controllers\GuardianshipRecycleBinController;


use Illuminate\Support\Facades\Hash;



// Language switcher (English / Arabic / Swahili). Locale resolution and page
// translation run for every web route via the middleware registered in
// bootstrap/app.php (SetLocale, TranslateResponse). See config/languages.php.
Route::get('/language/{locale}', [\App\Http\Controllers\LanguageController::class, 'switch'])
    ->where('locale', '[a-z]{2}')
    ->name('language.switch');


// Fatwa — public, no login required. Anyone visiting the site can read
// published Islamic rulings; only the Director can create/edit them
// (see the fatwa-admin routes further down, inside the AdminAuth group).
Route::get('/fatwa', [FatwaController::class, 'index'])->name('fatwa.public.index');
Route::get('/fatwa/{fatwa:slug}', [FatwaController::class, 'show'])->name('fatwa.public.show');

// Public certificate verification (QR codes and the homepage check form)
Route::get('/certificates/verify', [\App\Http\Controllers\CertificateController::class, 'verifyLookup'])
    ->middleware('throttle:30,1')->name('certificates.verify.lookup');
Route::get('/certificates/verify/{type}/{id}', [\App\Http\Controllers\CertificateController::class, 'verify'])
    ->whereNumber('id')->middleware('throttle:30,1')->name('certificates.verify');
Route::get('/consultancy/verify/{id}', function (\Illuminate\Http\Request $request, int $id) {
    return app(\App\Http\Controllers\CertificateController::class)->verify($request, 'consultancy', $id);
})->whereNumber('id')->middleware('throttle:30,1')->name('consultancy.verify');



Route::controller(AdminController::class)->group(function () {

    Route::group(['middleware' => ['AdminAuth']], function () {
        Route::group(['prefix' => '/users'], function () {

            Route::get('add-admin', 'addAdmin')->name('add.admin')->middleware('permission:users.create');
            Route::get('all-admins', 'addAdmins')->name('all.admins')->middleware('permission:users.view');
            Route::get('dashboard', 'adminDashboard')->name('user.dashboard');
            Route::get('dashboard/data', 'dashboardData')->name('user.dashboard.data');
            Route::get('dashboard/export/{format}', 'dashboardExport')->whereIn('format', ['pdf', 'xlsx', 'csv'])->name('user.dashboard.export');
            Route::get('login', 'userLogin')->name('user.login');
            Route::get('profile', 'userProfile')->name('user.profile');
            Route::get('/forgot-password', 'forgotPassword')->name('forgot-password');
            Route::get('/change-password', 'forcePasswordChange')->name('force-password-change');

            Route::delete('/admin/{id}', 'destroy')->name('admin.destroy')->middleware('permission:users.delete');

            Route::put('/admin/{admin}', 'updateAdmin')->name('admin.update')->middleware('permission:users.edit');
            Route::post('/store-admin', 'storeAdmin')->name('admin.store')->middleware('permission:users.create');
            Route::post('/admin/{id}/change-status', 'changeStatus')->name('admin.changeStatus')->middleware('permission:users.suspend|users.ban');
            Route::post('/admin/change-password', 'changePassword')->name('admin.change.password');
            Route::post('/update-credentials', 'updateCredentials')->name('update.credentials');
        });
    });

    Route::get('/clear-session', 'flushSession');
    Route::get('/reset-password-access-link', 'userLogin')->name('reset-password-access-link');
    Route::get('/user-logout', 'userLogout')->name('user.logout');
    Route::get('/admin/{admin}/edit', 'editAdmin')->name('admin.edit')->middleware(['AdminAuth', 'permission:users.edit']);
    Route::get('/password/reset/{id}', 'createNewPassword')->name('password/reset');

    Route::post('user-store-new-password', 'store_new_password')->name('user-store-new-password');
    Route::post('auth-user-check', 'checkUser')->name('auth-user-check');
    Route::post('user-generate-forgot-password-link', 'generateForgotPasswordLink')->name('user-generate-forgot-password-link');

});


Route::controller(MasterController::class)->group(function () {

    Route::group(['middleware' => ['AdminAuth']], function () {

        Route::get('/', 'landingHomePage')->name('landing.index');
        // Unfinished form drafts live in the browser (localStorage); this page just lists and resumes them.
        Route::get('/my-drafts', [\App\Http\Controllers\DraftController::class, 'index'])->name('drafts.index');
        Route::get('/convert-application', [ConvertController::class, 'create'])->name('convert.application')->middleware('permission:convert.create');

        // Nikah Routes 

        Route::get('nikah-dashboard', 'nikahDashboard')->name('nikah.dashboard')->middleware('permission:nikah.view');
        Route::get('/nikah', 'nikahRegistration')->name('landing.nikah')->middleware('permission:nikah.create');
        Route::get('/nikah/{id}/edit', 'editNikahApplication')->middleware('permission:nikah.edit');
        Route::get('/nikah/{id}/edit-form', 'editNikahForm')->name('nikah.edit.form')->middleware('permission:nikah.edit');
        Route::get('/nikah-applications', 'nikahApplications')->name('nikkah.applications')->middleware('permission:nikah.view');
        Route::get('/nikah/applications/{id}', 'shownikahApplicationInformation')
            ->name('nikah.show')->middleware('permission:nikah.view');

        Route::get('/nikah-status-applications/{statusId}', 'nikahStatusApplications')
            ->name('nikah.status.applications')->middleware('permission:nikah.view');

        Route::get('/certificate/view/{id}', 'viewCertificate')->middleware('permission:nikah.view');

        Route::delete('/nikah/{id}', 'deleteNikahApplication')->middleware('permission:nikah.delete');

        Route::post('/nikah/{id}/update', 'updateNikahApplication')->middleware('permission:nikah.edit');
        Route::post('/save-submitted-nikkah-application', 'saveNikahApplication')->name('nikkah.save')->middleware('permission:nikah.create');


        // Divorce Routes 

        Route::get('divorce-dashboard', 'divorceDashboard')->name('divorce.dashboard')->middleware('permission:divorce.view');
        Route::get('/divorce-application', [DivorceController::class, 'create'])->name('divorce.application')->middleware('permission:divorce.create');
        Route::get('/divorce/lookup-marriage', [DivorceController::class, 'lookupMarriage'])->name('divorce.lookup-marriage')->middleware('permission:divorce.create');
        Route::get('/divorce-status-applications/{statusId}', 'divorceStatusApplications')
            ->name('divorce.status.applications')->middleware('permission:divorce.view');

        Route::get('/divorce/{id}/edit', [DivorceController::class, 'edit'])->whereNumber('id')->name('divorce.edit.applications')->middleware('permission:divorce.edit');
        Route::get('/divorce/{id}/view', 'viewDivorceApplication')->name('divorce.view.applications')->middleware('permission:divorce.view');

        Route::get('/nikah/divorce/{id}', 'showdivorceApplicationInformation')
            ->name('nikah.show')->middleware('permission:divorce.view');

        Route::post('/save-submitted-divorce-application', [DivorceController::class, 'store'])->name('save.divorce.application')->middleware('permission:divorce.create');
        Route::post('/divorce/{id}/save', [DivorceController::class, 'update'])->whereNumber('id')->name('divorce.update')->middleware('permission:divorce.edit');

        Route::get('divorce/{id}/details', 'showDivorceInformation')->middleware('permission:divorce.view');

        // "Delete" = recycle bin (reason required); the bin itself is further down with the Nikah one.
        Route::delete('/divorce/{id}', [DivorceController::class, 'destroy'])->whereNumber('id')->middleware('permission:divorce.delete');

        // Inheritance Routes (same shape as Divorce: wizard form, lookups, recycle bin)

        Route::get('inheritance-dashboard', 'inheritanceDashboard')->name('inheritance.dashboard')->middleware('permission:inheritance.view');
        Route::get('/inheritance-application', [InheritanceController::class, 'create'])->name('inheritance.application')->middleware('permission:inheritance.create');
        Route::get('/inheritance-status-applications/{statusId}', 'inheritanceStatusApplications')
            ->name('inheritance.status.applications')->middleware('permission:inheritance.view');

        Route::get('/inheritance/lookup-marriage', [InheritanceController::class, 'lookupMarriage'])->name('inheritance.lookup-marriage')->middleware('permission:inheritance.create');
        Route::get('/inheritance/check-duplicate', [InheritanceController::class, 'checkDuplicate'])->name('inheritance.check-duplicate')->middleware('permission:inheritance.create');
        Route::post('/inheritance/calculate', [InheritanceController::class, 'calculate'])->name('inheritance.calculate')->middleware('permission:inheritance.view');

        Route::post('/save-inheritance-application', [InheritanceController::class, 'store'])->name('save.inheritance.application')->middleware('permission:inheritance.create');

        Route::get('/inheritance/{id}/edit', [InheritanceController::class, 'edit'])->whereNumber('id')->name('inheritance.edit.applications')->middleware('permission:inheritance.edit');
        Route::post('/inheritance/{id}/save', [InheritanceController::class, 'update'])->whereNumber('id')->name('inheritance.update')->middleware('permission:inheritance.edit');
        Route::get('/inheritance/{id}/details', [InheritanceController::class, 'details'])->whereNumber('id')->name('inheritance.details')->middleware('permission:inheritance.view');

        // "Delete" = recycle bin (reason required); the bin itself is further down with the Nikah and Divorce ones.
        Route::delete('/inheritance/{id}', [InheritanceController::class, 'destroy'])->whereNumber('id')->name('inheritance.delete')->middleware('permission:inheritance.delete');

        // Guardianship Routes (same shape as Divorce and Inheritance: wizard form, lookups, recycle bin)

        Route::get('guardianship-dashboard', 'guardianshipDashboard')->name('guardianship.dashboard')->middleware('permission:guardianship.view');
        Route::get('/guardianship-application', [GuardianshipController::class, 'create'])->name('guardianship.application')->middleware('permission:guardianship.create');
        Route::get('/guardianship-status-applications/{statusId}', 'guardianshipStatusApplications')
            ->name('guardianship.status.applications')->middleware('permission:guardianship.view');

        Route::get('/guardianship/check-duplicate', [GuardianshipController::class, 'checkDuplicate'])->name('guardianship.check-duplicate')->middleware('permission:guardianship.create');

        Route::post('/save-guardianship-application', [GuardianshipController::class, 'store'])->name('save.guardianship.application')->middleware('permission:guardianship.create');

        Route::get('/guardianship/{id}/edit', [GuardianshipController::class, 'edit'])->whereNumber('id')->name('guardianship.edit.applications')->middleware('permission:guardianship.edit');
        Route::post('/guardianship/{id}/save', [GuardianshipController::class, 'update'])->whereNumber('id')->name('guardianship.update')->middleware('permission:guardianship.edit');
        Route::get('/guardianship/{id}/details', [GuardianshipController::class, 'details'])->whereNumber('id')->name('guardianship.details')->middleware('permission:guardianship.view');

        // "Delete" = recycle bin (reason required); the bin itself is further down with the other ones.
        Route::delete('/guardianship/{id}', [GuardianshipController::class, 'destroy'])->whereNumber('id')->name('guardianship.delete')->middleware('permission:guardianship.delete');

        // Converts Routes (same shape as Divorce: wizard form, quick-view JSON, review, recycle bin)

        Route::get('/convert-status-applications/{statusId}', 'convertStatusApplications')->name('convert.status.applications')->middleware('permission:convert.view');
        Route::get('convert-dashboard', 'convertDashboard')->name('convert.dashboard')->middleware('permission:convert.view');
        Route::post('/save-convert-application', [ConvertController::class, 'store'])->name('save.convert.application')->middleware('permission:convert.create');
        Route::get('/convert/{id}/edit', [ConvertController::class, 'edit'])->whereNumber('id')->name('convert.edit.applications')->middleware('permission:convert.edit');
        Route::post('/convert/{id}/save', [ConvertController::class, 'update'])->whereNumber('id')->name('convert.update')->middleware('permission:convert.edit');
        Route::get('/convert/{id}/details', [ConvertController::class, 'details'])->whereNumber('id')->name('convert.details')->middleware('permission:convert.view');
        // "Delete" = recycle bin (reason required); the bin itself is further down with the other services' bins.
        Route::delete('/convert/{id}', [ConvertController::class, 'destroy'])->whereNumber('id')->name('convert.destroy')->middleware('permission:convert.delete');

        // Consultancy list and list-side status change (the rest of its routes are in the consultancy group further down)

        Route::get('/consultancy-status-applications/{statusId}', 'consultancyStatusApplications')->name('consultancy.status.applications')->middleware('permission:consultancy.view');

        // Users Routes

        Route::get('users-dashboard', 'usersDashboard')->name('users.dashboard')->middleware('permission:users.view');
        Route::get('add-users', 'addUsers')->name('add.users')->middleware('permission:users.create');
        Route::get('manage-users', 'manageUsers')->name('manage.users')->middleware('permission:users.view');
        Route::post('/save-user-application', 'saveNewUser')->name('save.new.user')->middleware('permission:users.create');

        Route::prefix('users')->group(function () {

            Route::get('/{id}', 'showUser');            // Show user
            Route::delete('/{id}', 'deleteUser')->middleware('permission:users.delete');       // Delete user
            Route::post('/{id}/update', 'updateUser')->middleware('permission:users.edit');
            Route::post('/{id}/change-status', 'changeUserStatus')->name('users.change.status')->middleware('permission:users.suspend|users.ban');
        });

        // Roles & Privileges Routes

        Route::prefix('roles')->group(function () {
            Route::get('/', [\App\Http\Controllers\RoleController::class, 'index'])->name('roles.index')->middleware('permission:roles.view');
            Route::post('/', [\App\Http\Controllers\RoleController::class, 'store'])->name('roles.store')->middleware('permission:roles.manage');
            Route::put('/{role}', [\App\Http\Controllers\RoleController::class, 'update'])->name('roles.update')->middleware('permission:roles.manage');
            Route::delete('/{role}', [\App\Http\Controllers\RoleController::class, 'destroy'])->name('roles.destroy')->middleware('permission:roles.manage');
        });

        // Fatwa Management Routes (Director only, in practice — see the
        // permission seeder: fatwa.* is only ever attached to full_access
        // roles unless you deliberately grant it to someone else)

        Route::prefix('fatwa-admin')->group(function () {
            Route::get('/', [FatwaAdminController::class, 'index'])->name('fatwa.admin.index')->middleware('permission:fatwa.view');
            Route::post('/', [FatwaAdminController::class, 'store'])->name('fatwa.admin.store')->middleware('permission:fatwa.create');
            Route::get('/{fatwa:id}/edit', [FatwaAdminController::class, 'edit'])->name('fatwa.admin.edit')->middleware('permission:fatwa.view');
            Route::put('/{fatwa:id}', [FatwaAdminController::class, 'update'])->name('fatwa.admin.update')->middleware('permission:fatwa.edit');
            Route::delete('/{fatwa:id}', [FatwaAdminController::class, 'destroy'])->name('fatwa.admin.destroy')->middleware('permission:fatwa.delete');
            Route::post('/{fatwa:id}/toggle-status', [FatwaAdminController::class, 'toggleStatus'])->name('fatwa.admin.toggle')->middleware('permission:fatwa.edit');
        });

        // Bulk Import Routes
        Route::prefix('bulk-import')->group(function () {
            Route::get('/', [BulkImportController::class, 'index'])->name('bulk-import.index')->middleware('permission:bulk_import.view');
            Route::post('/preview', [BulkImportController::class, 'preview'])->name('bulk-import.preview')->middleware('permission:bulk_import.run');
            Route::post('/commit', [BulkImportController::class, 'commit'])->name('bulk-import.commit')->middleware('permission:bulk_import.run');
            Route::get('/batch/{batch}', [BulkImportController::class, 'batchRows'])->name('bulk-import.batch')->middleware('permission:bulk_import.view');
        });

        // Chat Routes

        Route::prefix('chat')->middleware('permission:chat.view')->group(function () {
            Route::get('/', [ChatController::class, 'index'])->name('chat.index');
            Route::get('/conversations', [ChatController::class, 'conversations'])->name('chat.conversations');
            Route::get('/unread-count', [ChatController::class, 'unreadCount'])->name('chat.unread');
            Route::get('/users/search', [ChatController::class, 'searchUsers'])->name('chat.users.search');
            Route::get('/{conversation}/messages', [ChatController::class, 'messages'])->name('chat.messages');
            Route::get('/{conversation}/profile', [ChatController::class, 'profile'])->name('chat.profile');
            Route::get('/{conversation}/poll', [ChatController::class, 'poll'])->name('chat.poll');
            Route::post('/{conversation}/messages', [ChatController::class, 'store'])->name('chat.messages.store');

            // Streams attachments/avatars from the 'public' disk directly,
            // instead of relying on the public/storage symlink.
            Route::get('/attachments/{message}', [ChatController::class, 'attachment'])->name('chat.attachment');
            Route::get('/avatar', [ChatController::class, 'avatar'])->name('chat.avatar');

            Route::post('/start-direct', [ChatController::class, 'startDirect'])
                ->name('chat.start.direct')->middleware('permission:chat.create');
            Route::post('/create-group', [ChatController::class, 'createGroup'])
                ->name('chat.create.group')->middleware('permission:chat.create');
        });

        // Reports Routes

        Route::prefix('reports')->group(function () {
            Route::get('/', [\App\Http\Controllers\ReportController::class, 'hub'])->name('reports.hub');
            Route::get('/{module}', [\App\Http\Controllers\ReportController::class, 'index'])->name('reports.index');
            Route::get('/{module}/export/pdf', [\App\Http\Controllers\ReportController::class, 'exportPdf'])->name('reports.export.pdf');
            Route::get('/{module}/export/xlsx', [\App\Http\Controllers\ReportController::class, 'exportXlsx'])->name('reports.export.xlsx');
            Route::get('/{module}/export/csv', [\App\Http\Controllers\ReportController::class, 'exportCsv'])->name('reports.export.csv');
        });

        // Activity Logs (audit trail)

        Route::prefix('activity-logs')->middleware('permission:activity_logs.view')->group(function () {
            Route::get('/', [\App\Http\Controllers\ActivityLogController::class, 'index'])->name('activity-logs.index');
            Route::get('/export', [\App\Http\Controllers\ActivityLogController::class, 'exportCsv'])->name('activity-logs.export');
        });

        // Cascading Location Routes (Region/District/County/Mosque)

        Route::prefix('locations')->group(function () {
            Route::get('/regions', [\App\Http\Controllers\LocationController::class, 'regions'])->name('locations.regions');
            Route::get('/districts', [\App\Http\Controllers\LocationController::class, 'districts'])->name('locations.districts');
            Route::get('/counties', [\App\Http\Controllers\LocationController::class, 'counties'])->name('locations.counties');
            Route::get('/mosques', [\App\Http\Controllers\LocationController::class, 'mosques'])->name('locations.mosques');
        });

        // Certificates Module (Director-only: search, preview, quick-edit, bulk print)

        Route::prefix('certificates')->middleware('permission:certificates.view')->group(function () {
            Route::get('/', [\App\Http\Controllers\CertificateController::class, 'index'])->name('certificates.index');
            Route::get('/bulk-print', [\App\Http\Controllers\CertificateController::class, 'bulkPrint'])->name('certificates.bulk-print');
            Route::get('/{type}/{id}/preview', [\App\Http\Controllers\CertificateController::class, 'preview'])->name('certificates.preview');
            Route::post('/{type}/{id}/update-field', [\App\Http\Controllers\CertificateController::class, 'updateField'])->name('certificates.update-field');
            Route::post('/{type}/{id}/update-fields', [\App\Http\Controllers\CertificateController::class, 'updateFields'])->name('certificates.update-fields');
        });

        // Search Routes 
        Route::post('/smart-search', 'smartSearch');

        // Rendered Search Routes 

        Route::get('/nikah/view/{id}', 'viewNikahRecords')->middleware('permission:nikah.view');
        Route::get('/divorce/view/{id}', 'viewDivorceRecords')->middleware('permission:divorce.view');
        Route::get('/inheritance/view/{id}', 'viewInheritanceRecords')->middleware('permission:inheritance.view');
        Route::get('/guardianship/view/{id}', 'viewGuardianshipRecords')->middleware('permission:guardianship.view');
        // Old Converts search links land on the record page, like every other service's record page.
        Route::get('/convert/view/{id}', fn ($id) => redirect()->route('records.show', ['module' => 'convert', 'id' => $id]))->whereNumber('id')->middleware('permission:convert.view');

    });
});

// Record detail pages (Nikah, Divorce, Inheritance, Guardianship, Convert).
// Access and jurisdiction are checked inside RecordController.
Route::middleware(['AdminAuth'])->group(function () {
    Route::get('/records/{module}/{id}', [RecordController::class, 'show'])
        ->where('module', 'nikah|divorce|inheritance|guardianship|convert')
        ->where('id', '[0-9]+')
        ->name('records.show');
});

// One recycle bin for Nikah, Divorce, Inheritance, Converts, Guardianship and Consultancy: the officer switches category on the page.
// Which categories appear depends on their <service>.delete permissions (checked in the controller).
Route::middleware(['AdminAuth'])->group(function () {
    Route::get('/recycle-bin', [\App\Http\Controllers\RecycleBinController::class, 'index'])->name('recycle-bin');
});

// Nikah recycle bin: delete is reversible for 30 days, purge is permanent (Director only).
Route::middleware(['AdminAuth'])->group(function () {
    // Old per-service address: now just opens the shared recycle bin on this category.
    Route::get('/nikah-recycle-bin', fn () => redirect()->route('recycle-bin', ['category' => 'nikah']))
        ->middleware('permission:nikah.delete')->name('nikah.recycle-bin');
    Route::post('/nikah/{id}/restore', [NikahRecycleBinController::class, 'restore'])
        ->whereNumber('id')->middleware('permission:nikah.delete')->name('nikah.restore');
    Route::delete('/nikah/{id}/purge', [NikahRecycleBinController::class, 'purge'])
        ->whereNumber('id')->middleware('permission:nikah.delete')->name('nikah.purge');
});

// Divorce recycle bin: delete is reversible for 30 days, purge is permanent (Director only).
Route::middleware(['AdminAuth'])->group(function () {
    // Old per-service address: now just opens the shared recycle bin on this category.
    Route::get('/divorce-recycle-bin', fn () => redirect()->route('recycle-bin', ['category' => 'divorce']))
        ->middleware('permission:divorce.delete')->name('divorce.recycle-bin');
    Route::post('/divorce/{id}/restore', [DivorceRecycleBinController::class, 'restore'])
        ->whereNumber('id')->middleware('permission:divorce.delete')->name('divorce.restore');
    Route::delete('/divorce/{id}/purge', [DivorceRecycleBinController::class, 'purge'])
        ->whereNumber('id')->middleware('permission:divorce.delete')->name('divorce.purge');
});

// Inheritance recycle bin: delete is reversible for 30 days, purge is permanent (Director only).
Route::middleware(['AdminAuth'])->group(function () {
    // Old per-service address: now just opens the shared recycle bin on this category.
    Route::get('/inheritance-recycle-bin', fn () => redirect()->route('recycle-bin', ['category' => 'inheritance']))
        ->middleware('permission:inheritance.delete')->name('inheritance.recycle-bin');
    Route::post('/inheritance/{id}/restore', [InheritanceRecycleBinController::class, 'restore'])
        ->whereNumber('id')->middleware('permission:inheritance.delete')->name('inheritance.restore');
    Route::delete('/inheritance/{id}/purge', [InheritanceRecycleBinController::class, 'purge'])
        ->whereNumber('id')->middleware('permission:inheritance.delete')->name('inheritance.purge');
});

// Converts recycle bin: delete is reversible for 30 days, purge is permanent (Director only).
Route::middleware(['AdminAuth'])->group(function () {
    // Old per-service address: now just opens the shared recycle bin on this category.
    Route::get('/convert-recycle-bin', fn () => redirect()->route('recycle-bin', ['category' => 'convert']))
        ->middleware('permission:convert.delete')->name('convert.recycle-bin');
    Route::post('/convert/{id}/restore', [ConvertRecycleBinController::class, 'restore'])
        ->whereNumber('id')->middleware('permission:convert.delete')->name('convert.restore');
    Route::delete('/convert/{id}/purge', [ConvertRecycleBinController::class, 'purge'])
        ->whereNumber('id')->middleware('permission:convert.delete')->name('convert.purge');
});

// Guardianship recycle bin: delete is reversible for 30 days, purge is permanent (Director only).
Route::middleware(['AdminAuth'])->group(function () {
    Route::get('/guardianship-recycle-bin', fn () => redirect()->route('recycle-bin', ['category' => 'guardianship']))
        ->middleware('permission:guardianship.delete')->name('guardianship.recycle-bin');
    Route::post('/guardianship/{id}/restore', [GuardianshipRecycleBinController::class, 'restore'])
        ->whereNumber('id')->middleware('permission:guardianship.delete')->name('guardianship.restore');
    Route::delete('/guardianship/{id}/purge', [GuardianshipRecycleBinController::class, 'purge'])
        ->whereNumber('id')->middleware('permission:guardianship.delete')->name('guardianship.purge');
});



// Consultancy Routes (same shape as Guardianship: wizard form, quick-view JSON, review / sign workflow, recycle bin)
Route::prefix('consultancy')->middleware(['AdminAuth', 'permission:consultancy.view'])->group(function () {
    Route::get('/', [ConsultancyController::class, 'index'])->name('consultancy.index');
    Route::get('/dashboard', [ConsultancyController::class, 'dashboard'])->name('consultancy.dashboard');
    Route::get('/create', [ConsultancyController::class, 'create'])->name('consultancy.create')->middleware('permission:consultancy.create');
    Route::get('/check-duplicate', [ConsultancyController::class, 'checkDuplicate'])->name('consultancy.check-duplicate')->middleware('permission:consultancy.create');
    Route::post('/', [ConsultancyController::class, 'store'])->name('consultancy.store')->middleware('permission:consultancy.create');

    Route::get('/{id}', [ConsultancyController::class, 'show'])->whereNumber('id')->name('consultancy.show');
    Route::get('/{id}/edit', [ConsultancyController::class, 'edit'])->whereNumber('id')->name('consultancy.edit')->middleware('permission:consultancy.edit');
    Route::post('/{id}/save', [ConsultancyController::class, 'update'])->whereNumber('id')->name('consultancy.update')->middleware('permission:consultancy.edit');
    Route::get('/{id}/details', [ConsultancyController::class, 'details'])->whereNumber('id')->name('consultancy.details');
    Route::get('/{id}/print', [ConsultancyController::class, 'printCertificate'])->whereNumber('id')->name('consultancy.print');

    // "Delete" = recycle bin (reason required); the bin itself is the shared one (see /recycle-bin).
    Route::delete('/{id}', [ConsultancyController::class, 'destroy'])->whereNumber('id')->name('consultancy.destroy')->middleware('permission:consultancy.delete');

    Route::post('/{id}/review', [ConsultancyController::class, 'review'])->whereNumber('id')->name('consultancy.review')->middleware('permission:consultancy.review');
    Route::post('/{id}/sign', [ConsultancyController::class, 'sign'])->whereNumber('id')->name('consultancy.sign')->middleware('permission:consultancy.sign');
    Route::post('/{id}/reject', [ConsultancyController::class, 'reject'])->whereNumber('id')->name('consultancy.reject')->middleware('permission:consultancy.review');
    Route::post('/{id}/status', [ConsultancyController::class, 'updateStatus'])->whereNumber('id')->name('consultancy.status')->middleware('permission:consultancy.review');
});

// Consultancy recycle bin: delete is reversible for 30 days, purge is permanent (Director only).
Route::middleware(['AdminAuth'])->group(function () {
    Route::get('/consultancy-recycle-bin', fn () => redirect()->route('recycle-bin', ['category' => 'consultancy']))
        ->middleware('permission:consultancy.delete')->name('consultancy.recycle-bin');
    Route::post('/consultancy/{id}/restore', [ConsultancyRecycleBinController::class, 'restore'])
        ->whereNumber('id')->middleware('permission:consultancy.delete')->name('consultancy.restore');
    Route::delete('/consultancy/{id}/purge', [ConsultancyRecycleBinController::class, 'purge'])
        ->whereNumber('id')->middleware('permission:consultancy.delete')->name('consultancy.purge');
});


// Payments (UMSC360 mobile money). Officers pay for an application from the wizard's last step;
// the Director / full-access staff manage fees, see the wallet and request withdrawals (payments.* permissions).
Route::prefix('payments')->middleware(['AdminAuth'])->group(function () {
    // Officer side: authorisation per service (<module>.create) is checked in the controller.
    Route::post('/initiate', [PaymentController::class, 'initiate'])->middleware('throttle:12,1')->name('payments.initiate');
    Route::get('/unclaimed', [PaymentController::class, 'unclaimed'])->name('payments.unclaimed');
    Route::get('/status/{reference}', [PaymentController::class, 'status'])->where('reference', '[A-Za-z0-9]+')->name('payments.status');

    // Administration
    Route::get('/', [PaymentController::class, 'index'])->name('payments.index')->middleware('permission:payments.view');
    Route::get('/wallet', [PaymentController::class, 'wallet'])->name('payments.wallet')->middleware('permission:payments.view');
    Route::get('/withdrawals', [PaymentController::class, 'withdrawals'])->name('payments.withdrawals')->middleware('permission:payments.view');
    Route::post('/{payment}/recheck', [PaymentController::class, 'recheck'])->whereNumber('payment')->name('payments.recheck')->middleware('permission:payments.view');
    Route::post('/settings', [PaymentController::class, 'saveSettings'])->name('payments.settings')->middleware('permission:payments.manage');
    Route::post('/withdraw', [PaymentController::class, 'withdraw'])->name('payments.withdraw')->middleware(['permission:payments.withdraw', 'throttle:5,1']);
});


// Approval engine: inbox, case trail, actions, designer, delegation.
Route::prefix('approvals')->middleware(['AdminAuth'])->group(function () {
    $c = \App\Http\Controllers\ApprovalController::class;
    $w = \App\Http\Controllers\ApprovalWorkflowController::class;
    $d = \App\Http\Controllers\ApprovalDelegationController::class;

    Route::get('/', [$c, 'inbox'])->name('approvals.inbox')->middleware('permission:approvals.view');
    Route::get('/monitor', [$c, 'monitor'])->name('approvals.monitor')->middleware('permission:approvals.monitor|approvals.manage');

    Route::get('/delegations', [$d, 'index'])->name('approvals.delegations')->middleware('permission:approvals.delegate|approvals.manage');
    Route::post('/delegations', [$d, 'store'])->name('approvals.delegations.store')->middleware('permission:approvals.delegate|approvals.manage');
    Route::post('/delegations/{delegation}/revoke', [$d, 'revoke'])->whereNumber('delegation')->name('approvals.delegations.revoke')->middleware('permission:approvals.delegate|approvals.manage');

    Route::middleware('permission:approvals.manage')->prefix('workflows')->group(function () use ($w) {
        Route::get('/', [$w, 'index'])->name('approvals.workflows.index');
        Route::get('/users', [$w, 'users'])->name('approvals.workflows.users');
        Route::post('/reasons', [$w, 'saveReason'])->name('approvals.reasons.save');
        Route::delete('/reasons/{reason}', [$w, 'deleteReason'])->whereNumber('reason')->name('approvals.reasons.delete');
        Route::get('/{module}', [$w, 'designer'])->name('approvals.workflows.designer');
        Route::post('/{module}/save', [$w, 'save'])->name('approvals.workflows.save');
        Route::post('/{module}/discard', [$w, 'discard'])->name('approvals.workflows.discard');
        Route::post('/{module}/publish', [$w, 'publish'])->name('approvals.workflows.publish');
        Route::post('/{module}/toggle', [$w, 'toggle'])->name('approvals.workflows.toggle');
        Route::post('/{module}/simulate', [$w, 'simulate'])->name('approvals.workflows.simulate');
    });

    // Case pages. Visibility is checked inside the controller (same jurisdiction rules as the record lists).
    Route::get('/{approval}', [$c, 'show'])->whereNumber('approval')->name('approvals.show');
    Route::get('/{approval}/data', [$c, 'data'])->whereNumber('approval')->name('approvals.data');
    Route::post('/{approval}/act', [$c, 'act'])->whereNumber('approval')->name('approvals.act');
    Route::get('/{approval}/assignees', [$c, 'assignees'])->whereNumber('approval')->name('approvals.assignees');
    Route::get('/{approval}/verify', [$c, 'verify'])->whereNumber('approval')->name('approvals.verify');
});
