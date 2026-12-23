<?php

use App\Http\Controllers\SecurityAttendanceController;
use App\Http\Controllers\Admin\BackpackLoginController;
use App\Http\Controllers\Admin\TwoFactorChallengeController;
use App\Http\Middleware\EnsureEventAccess;
use Illuminate\Support\Facades\Route;

Route::prefix(config('backpack.base.route_prefix', 'admin'))
    ->middleware(config('backpack.base.web_middleware', 'web'))
    ->group(function () {
        Route::post('login', [BackpackLoginController::class, 'login'])->middleware('throttle:10,1');
        Route::get('two-factor/setup', [TwoFactorChallengeController::class, 'setup'])->name('backpack.two-factor.setup');
        Route::post('two-factor/setup', [TwoFactorChallengeController::class, 'enroll'])->middleware('throttle:6,1')->name('backpack.two-factor.enroll');
        Route::get('two-factor/challenge', [TwoFactorChallengeController::class, 'challenge'])->name('backpack.two-factor.challenge');
        Route::post('two-factor/challenge', [TwoFactorChallengeController::class, 'verify'])->middleware('throttle:6,1')->name('backpack.two-factor.verify');
        Route::get('two-factor/recovery-codes', [TwoFactorChallengeController::class, 'recoveryCodes'])->name('backpack.two-factor.recovery');
        Route::post('two-factor/recovery-codes/complete', [TwoFactorChallengeController::class, 'finishRecoveryCodes'])->name('backpack.two-factor.recovery.complete');
        Route::post('two-factor/cancel', [TwoFactorChallengeController::class, 'cancel'])->name('backpack.two-factor.cancel');
    });

// --------------------------
// Custom Backpack Routes
// --------------------------
// This route file is loaded automatically by Backpack\CRUD.
// Routes you generate using Backpack\Generators will be placed here.

Route::group([
    'prefix' => config('backpack.base.route_prefix', 'admin'),
    'middleware' => array_merge(
        (array) config('backpack.base.web_middleware', 'web'),
        (array) config('backpack.base.middleware_key', 'admin')
    ),
    'namespace' => 'App\Http\Controllers\Admin',
], function () { // custom admin routes
    Route::get('logout-home', [\App\Http\Controllers\Admin\LogoutController::class, 'logout'])->name('backpack.logout.home');
    Route::get('parent/account', [\App\Http\Controllers\Admin\ParentPortalController::class, 'account'])->name('parent.account');
    Route::get('parent/children/{student}', [\App\Http\Controllers\Admin\ParentPortalController::class, 'show'])->name('parent.children.show');
    Route::post('parent/children/{student}/absences', [\App\Http\Controllers\Admin\ParentPortalController::class, 'reportAbsence'])->name('parent.children.absences.store');
    Route::delete('parent/children/{student}/absences/{notice}', [\App\Http\Controllers\Admin\ParentPortalController::class, 'cancelAbsence'])->name('parent.children.absences.cancel');
    Route::get('parent/children/{student}/photo', [\App\Http\Controllers\Admin\ParentPortalController::class, 'photo'])->name('parent.children.photo');
    Route::get('parent/children/{student}/invoice', [\App\Http\Controllers\Admin\StudentFeeController::class, 'invoice'])->name('parent.children.invoice');
    Route::get('parent/receipts/{receipt}/download', [\App\Http\Controllers\PaymentReceiptController::class, 'download'])->name('parent.receipts.download');
    Route::get('security-attendance', [SecurityAttendanceController::class, 'index'])->name('security.attendance');
    Route::get('security-attendance/search', [SecurityAttendanceController::class, 'search'])->name('security.attendance.search');
    Route::post('security-attendance/drop-off', [SecurityAttendanceController::class, 'dropOff'])->name('security.attendance.drop-off');
    Route::post('security-attendance/pick-up', [SecurityAttendanceController::class, 'pickUp'])->name('security.attendance.pick-up');
    Route::get('security-attendance/kiosk', [SecurityAttendanceController::class, 'kiosk'])->name('security.attendance.kiosk');
    Route::post('security-attendance/scan', [SecurityAttendanceController::class, 'scan'])
        ->middleware('throttle:120,1')
        ->name('security.attendance.scan');

    Route::get('my-account', 'PersonCrudController@myAccount')->name('person.my-account');
    Route::get('mail-accounts/{mailAccount}', [\App\Http\Controllers\Admin\InfoMailController::class, 'show'])
        ->whereIn('mailAccount', ['info', 'finance'])
        ->name('mail-accounts.show');
    Route::post('mail-accounts/{mailAccount}/password', [\App\Http\Controllers\Admin\InfoMailController::class, 'revealPassword'])
        ->whereIn('mailAccount', ['info', 'finance'])
        ->middleware('throttle:5,1')
        ->name('mail-accounts.password');

    Route::middleware(\App\Http\Middleware\EnsureFounder::class)->group(function () {
        Route::get('academy-settings', [\App\Http\Controllers\Admin\AcademySettingsController::class, 'edit'])->name('academy.settings');
        Route::put('academy-settings', [\App\Http\Controllers\Admin\AcademySettingsController::class, 'update'])->name('academy.settings.update');
        Route::get('academy-settings/assets/{asset}', [\App\Http\Controllers\Admin\AcademySettingsController::class, 'asset'])->name('academy.settings.asset');
        Route::post('academy-settings/documents', [\App\Http\Controllers\Admin\AcademySettingsController::class, 'storeDocument'])->name('academy.settings.documents.store');
        Route::get('academy-settings/documents/{document}', [\App\Http\Controllers\Admin\AcademySettingsController::class, 'downloadDocument'])->name('academy.settings.documents.download');
        Route::delete('academy-settings/documents/{document}', [\App\Http\Controllers\Admin\AcademySettingsController::class, 'deleteDocument'])->name('academy.settings.documents.delete');
    });
    Route::get('my-payslips', [\App\Http\Controllers\Admin\PayrollController::class, 'myPayslips'])->name('payroll.mine');
    Route::get('payslips/{entry}', [\App\Http\Controllers\Admin\PayrollController::class, 'payslip'])->name('payroll.payslip');
    Route::get('my-documents', [\App\Http\Controllers\Admin\StaffDocumentController::class, 'mine'])->name('staff-documents.mine');
    Route::get('my-documents/{document}/download', [\App\Http\Controllers\Admin\StaffDocumentController::class, 'download'])->name('staff-documents.download');
    Route::get('staff-documents', [\App\Http\Controllers\Admin\StaffDocumentController::class, 'index'])->name('staff-documents.index');
    Route::get('staff-documents/create', [\App\Http\Controllers\Admin\StaffDocumentController::class, 'create'])->name('staff-documents.create');
    Route::post('staff-documents/sanitize', [\App\Http\Controllers\Admin\StaffDocumentController::class, 'sanitize'])->name('staff-documents.sanitize');
    Route::post('staff-documents', [\App\Http\Controllers\Admin\StaffDocumentController::class, 'store'])->name('staff-documents.store');
    Route::get('staff-documents/{document}/edit', [\App\Http\Controllers\Admin\StaffDocumentController::class, 'edit'])->name('staff-documents.edit');
    Route::put('staff-documents/{document}', [\App\Http\Controllers\Admin\StaffDocumentController::class, 'update'])->name('staff-documents.update');
    Route::get('staff-documents/{document}/preview', [\App\Http\Controllers\Admin\StaffDocumentController::class, 'preview'])->name('staff-documents.preview');
    Route::post('staff-documents/{document}/publish', [\App\Http\Controllers\Admin\StaffDocumentController::class, 'publish'])->name('staff-documents.publish');
    Route::get('payroll', [\App\Http\Controllers\Admin\PayrollController::class, 'index'])->name('payroll.index');
    Route::post('payroll', [\App\Http\Controllers\Admin\PayrollController::class, 'store'])->name('payroll.store');
    Route::get('payroll/{payroll}', [\App\Http\Controllers\Admin\PayrollController::class, 'show'])->name('payroll.show');
    Route::delete('payroll/{payroll}', [\App\Http\Controllers\Admin\PayrollController::class, 'destroy'])->name('payroll.destroy');
    Route::get('payroll/{payroll}/entries/create', [\App\Http\Controllers\Admin\PayrollController::class, 'entryForm'])->name('payroll.entries.create');
    Route::get('payroll/{payroll}/entries/{entry}/edit', [\App\Http\Controllers\Admin\PayrollController::class, 'entryForm'])->name('payroll.entries.edit');
    Route::post('payroll/{payroll}/entries', [\App\Http\Controllers\Admin\PayrollController::class, 'saveEntry'])->name('payroll.entries.store');
    Route::put('payroll/{payroll}/entries/{entry}', [\App\Http\Controllers\Admin\PayrollController::class, 'saveEntry'])->name('payroll.entries.update');
    Route::delete('payroll/{payroll}/entries/{entry}', [\App\Http\Controllers\Admin\PayrollController::class, 'deleteEntry'])->name('payroll.entries.destroy');
    Route::get('payroll/{payroll}/bank-letter', [\App\Http\Controllers\Admin\PayrollController::class, 'bankDocument'])->name('payroll.bank');
    Route::post('payroll/{payroll}/email-bank', [\App\Http\Controllers\Admin\PayrollController::class, 'emailBank'])->middleware('throttle:3,1')->name('payroll.email');
    Route::post('payroll/{payroll}/actions/{action}', [\App\Http\Controllers\Admin\PayrollController::class, 'transition'])->name('payroll.action');

    Route::get('expenses', [\App\Http\Controllers\Admin\ExpenseController::class, 'index'])->name('expenses.index');
    Route::get('expenses/create', [\App\Http\Controllers\Admin\ExpenseController::class, 'form'])->name('expenses.create');
    Route::post('expenses', [\App\Http\Controllers\Admin\ExpenseController::class, 'save'])->name('expenses.store');
    Route::get('expenses/{expense}', [\App\Http\Controllers\Admin\ExpenseController::class, 'show'])->name('expenses.show');
    Route::get('expenses/{expense}/edit', [\App\Http\Controllers\Admin\ExpenseController::class, 'form'])->name('expenses.edit');
    Route::put('expenses/{expense}', [\App\Http\Controllers\Admin\ExpenseController::class, 'save'])->name('expenses.update');
    Route::delete('expenses/{expense}', [\App\Http\Controllers\Admin\ExpenseController::class, 'destroy'])->name('expenses.destroy');
    Route::post('expenses/{expense}/actions/{action}', [\App\Http\Controllers\Admin\ExpenseController::class, 'transition'])->name('expenses.action');
    Route::post('expenses/{expense}/receipt', [\App\Http\Controllers\Admin\ExpenseController::class, 'uploadReceipt'])->name('expenses.receipt');
    Route::get('expenses/{expense}/attachments/{asset}', [\App\Http\Controllers\Admin\ExpenseController::class, 'attachment'])->name('expenses.attachment');
    Route::get('expenses/{expense}/bank-letter', [\App\Http\Controllers\Admin\ExpenseController::class, 'bankDocument'])->name('expenses.bank');
    Route::get('student-fees', [\App\Http\Controllers\Admin\StudentFeeController::class, 'index'])->name('student-fees.index');
    Route::post('student-fees/charges', [\App\Http\Controllers\Admin\StudentFeeController::class, 'createCharge'])->name('student-fees.charges');
    Route::post('student-fees/charges/all', [\App\Http\Controllers\Admin\StudentFeeController::class, 'createChargesForAll'])->name('student-fees.charges.all');
    Route::post('student-fees/{charge}/payments', [\App\Http\Controllers\Admin\StudentFeeController::class, 'recordPayment'])->name('student-fees.payments');
    Route::post('student-fees/{charge}/wallet', [\App\Http\Controllers\Admin\StudentFeeController::class, 'applyWallet'])->name('student-fees.wallet');
    Route::get('student-fees/{student}/invoice', [\App\Http\Controllers\Admin\StudentFeeController::class, 'invoice'])->name('student-fees.invoice');
    Route::get('student-fees/receipts/{receipt}/download', [\App\Http\Controllers\PaymentReceiptController::class, 'download'])->name('student-fees.receipts.download');

    Route::middleware([
        \App\Http\Middleware\BlockSecurityRole::class,
        \App\Http\Middleware\RestrictAccountantRole::class,
    ])->group(function () {
        Route::middleware(\App\Http\Middleware\EnsureAdminOrFounder::class)->group(function () {
            Route::crud('academy-fee', 'AcademyFeeCrudController');
            Route::get('access-cards', [\App\Http\Controllers\Admin\AccessCardController::class, 'index'])->name('access-cards.index');
        });
        Route::crud('sac-role', 'SacRoleCrudController');
        Route::get('person/students/search', 'PersonCrudController@searchStudents')->name('person.students.search');        Route::get('person/students/{student}/details', 'PersonCrudController@showStudentDetails')->name('person.students.details');
        Route::post('person/{id}/send-registration-invite', 'PersonCrudController@sendRegistrationInvite')
            ->middleware('throttle:6,1')
            ->name('person.registration.invite');
        Route::post('person/{id}/reset-two-factor', 'PersonCrudController@resetTwoFactor')
            ->middleware('throttle:6,1')
            ->name('person.two-factor.reset');
        Route::crud('person', 'PersonCrudController');
        Route::middleware(\App\Http\Middleware\EnsureFounder::class)->group(function () {
            Route::crud('management-member', 'ManagementMemberCrudController');
            Route::crud('staff-member', 'StaffMemberCrudController');
        });
        Route::crud('job-opening', 'JobOpeningCrudController');
        Route::middleware(EnsureEventAccess::class)->group(function () {
            Route::crud('event', 'EventCrudController');
        });
        Route::get('job-application/{id}/resume', 'JobApplicationCrudController@downloadResume')->name('job-application.resume');
        Route::crud('job-application', 'JobApplicationCrudController');
        Route::middleware(\App\Http\Middleware\EnsureAttendanceAccess::class)->group(function () {
            Route::crud('attendance', 'AttendanceCrudController');
        });
    });
}); // this should be the absolute last line of this file

/**
 * DO NOT ADD ANYTHING HERE.
 */

