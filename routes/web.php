<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\ClientDesk\CompanyController;
use App\Http\Controllers\ClientDesk\ContactController;
use App\Http\Controllers\ClientDesk\DealController;
use App\Http\Controllers\ClientDesk\FollowUpController;
use App\Http\Controllers\ClientDesk\ImportController;
use App\Http\Controllers\ClientDesk\MailSyncController;
use App\Http\Controllers\ClientDesk\PipelineController;
use App\Http\Controllers\ClientDesk\PortalAccessController;
use App\Http\Controllers\ClientDesk\PortalSettingsController;
use App\Http\Controllers\ClientDesk\ReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\MembersController;
use App\Http\Controllers\Operator\OperatorController;
use App\Http\Controllers\Portal\PortalController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TransferOwnershipController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Controllers\WorkspaceSettingsController;
use Illuminate\Support\Facades\Route;

// Public pages
Route::view('/', 'public.home')->name('home');

// Customer portal: customers sign in with a one-time emailed link, never a password.
Route::prefix('portal/{ws}')->name('portal.')->middleware('throttle:portal')->group(function () {
    Route::get('/', [PortalController::class, 'show'])->name('show');
    Route::post('/link', [PortalController::class, 'link'])->middleware('throttle:portal-link')->name('link');
    Route::get('/enter/{token}', [PortalController::class, 'token'])->name('token');
    Route::get('/enter', [PortalController::class, 'enter'])->name('enter');
    Route::post('/enter', [PortalController::class, 'enterStore'])->name('enter.store');
    Route::get('/home', [PortalController::class, 'home'])->name('home');
    Route::post('/messages', [PortalController::class, 'message'])->name('messages');
    Route::post('/leave', [PortalController::class, 'leave'])->name('leave');
    Route::post('/close', [PortalController::class, 'close'])->name('close');
});

// Installer: closed until a setup secret exists, closed for good after setup.
Route::prefix('install')->name('install.')->group(function () {
    Route::get('/', [InstallController::class, 'show'])->name('show');
    Route::post('/unlock', [InstallController::class, 'unlock'])->middleware('throttle:installer')->name('unlock');
    Route::post('/', [InstallController::class, 'store'])->middleware('throttle:installer')->name('store');
});

// Guests
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:auth-mail')->name('register.store');
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:auth-mail')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'exchange'])->name('password.reset');
    Route::get('/reset-password', [PasswordResetController::class, 'edit'])->name('password.reset.form');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:auth-mail')->name('password.update');
});

// Invitations: the emailed token is exchanged for the session, then accepted by POST.
Route::get('/invitations/{token}', [InvitationController::class, 'show'])->middleware('throttle:invitations')->name('invitations.show');
Route::get('/invitation', [InvitationController::class, 'accept'])->name('invitations.accept.show');
Route::post('/invitation', [InvitationController::class, 'store'])->middleware(['auth', 'verified', 'throttle:invitations'])->name('invitations.accept');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'show'])->middleware('signed')->name('verification.verify');
    Route::post('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])->middleware(['signed', 'throttle:auth-mail'])->name('verification.confirm');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])->middleware('throttle:auth-mail')->name('verification.send');

    Route::get('/confirm-password', [ConfirmPasswordController::class, 'show'])->name('password.confirm');
    Route::post('/confirm-password', [ConfirmPasswordController::class, 'store'])->middleware('throttle:auth-mail')->name('password.confirm.store');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');

    Route::get('/workspaces/create', [WorkspaceController::class, 'create'])->name('workspaces.create');
    Route::post('/workspaces', [WorkspaceController::class, 'store'])->name('workspaces.store');
    Route::post('/workspaces/switch', [WorkspaceController::class, 'switch'])->name('workspaces.switch');

    Route::middleware('operator')->prefix('operator')->name('operator.')->group(function () {
        Route::get('/', [OperatorController::class, 'show'])->name('show');
        Route::put('/', [OperatorController::class, 'update'])->name('update');
        Route::post('/test-mail', [OperatorController::class, 'testMail'])->middleware('throttle:auth-mail')->name('test-mail');
    });

    // Workspace routes resolve {ws} through the user's active membership.
    Route::prefix('w/{ws}')->middleware('workspace')->group(function () {
        Route::get('/', [WorkspaceController::class, 'show'])->name('workspaces.show');
        Route::get('/members', MembersController::class)->name('workspaces.members');
        Route::get('/settings', WorkspaceSettingsController::class)->name('workspaces.settings');
        Route::post('/transfer', TransferOwnershipController::class)->middleware('recent.password')->name('workspaces.transfer');
        Route::delete('/', [WorkspaceController::class, 'destroy'])->middleware('recent.password')->name('workspaces.destroy');

        Route::get('/files', [AttachmentController::class, 'index'])->name('files.index');
        Route::post('/files', [AttachmentController::class, 'store'])->name('files.store');
        Route::get('/files/{attachment}', [AttachmentController::class, 'download'])->whereNumber('attachment')->name('files.download');
        Route::delete('/files/{attachment}', [AttachmentController::class, 'destroy'])->whereNumber('attachment')->name('files.destroy');

        Route::get('/activity', [ActivityController::class, 'index'])->name('activity.index');
        Route::get('/activity/export', [ActivityController::class, 'export'])->name('activity.export');

        Route::post('/deliveries/{delivery}/retry', [DeliveryController::class, 'retry'])->whereNumber('delivery')->name('deliveries.retry');

        // ClientDesk. Record ids are looked up inside the workspace, then checked by policy.
        Route::get('/today', [FollowUpController::class, 'today'])->name('today');
        Route::post('/reminders/{reminder}/complete', [FollowUpController::class, 'complete'])->whereNumber('reminder')->name('reminders.complete');
        Route::patch('/reminders/{reminder}', [FollowUpController::class, 'reschedule'])->whereNumber('reminder')->name('reminders.update');

        Route::get('/contacts', [ContactController::class, 'index'])->name('contacts.index');
        Route::get('/contacts/create', [ContactController::class, 'create'])->name('contacts.create');
        Route::post('/contacts', [ContactController::class, 'store'])->name('contacts.store');
        Route::get('/contacts/export', [ContactController::class, 'export'])->name('contacts.export');
        Route::get('/contacts/{contact}', [ContactController::class, 'show'])->whereNumber('contact')->name('contacts.show');
        Route::get('/contacts/{contact}/edit', [ContactController::class, 'edit'])->whereNumber('contact')->name('contacts.edit');
        Route::put('/contacts/{contact}', [ContactController::class, 'update'])->whereNumber('contact')->name('contacts.update');
        Route::delete('/contacts/{contact}', [ContactController::class, 'destroy'])->whereNumber('contact')->middleware('recent.password')->name('contacts.destroy');
        Route::post('/contacts/{contact}/state', [ContactController::class, 'state'])->whereNumber('contact')->name('contacts.state');
        Route::post('/contacts/{contact}/qualify', [ContactController::class, 'qualify'])->whereNumber('contact')->name('contacts.qualify');
        Route::post('/contacts/{contact}/activities', [FollowUpController::class, 'storeActivity'])->whereNumber('contact')->name('contacts.activities.store');
        Route::post('/contacts/{contact}/reminders', [FollowUpController::class, 'storeReminder'])->whereNumber('contact')->name('contacts.reminders.store');

        Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');
        Route::post('/companies', [CompanyController::class, 'store'])->name('companies.store');
        Route::get('/companies/{company}/edit', [CompanyController::class, 'edit'])->whereNumber('company')->name('companies.edit');
        Route::put('/companies/{company}', [CompanyController::class, 'update'])->whereNumber('company')->name('companies.update');

        Route::get('/imports/new', [ImportController::class, 'create'])->name('imports.create');
        Route::post('/imports/preview', [ImportController::class, 'preview'])->middleware('throttle:imports')->name('imports.preview');
        Route::get('/imports/{import}', [ImportController::class, 'show'])->whereNumber('import')->name('imports.show');
        Route::put('/imports/{import}/mapping', [ImportController::class, 'mapping'])->whereNumber('import')->name('imports.mapping');
        Route::post('/imports/{import}/apply', [ImportController::class, 'apply'])->whereNumber('import')->name('imports.apply');

        Route::get('/pipeline', [PipelineController::class, 'index'])->name('pipeline.index');
        Route::get('/pipeline/settings', [PipelineController::class, 'settings'])->name('pipeline.settings');
        Route::put('/pipeline/settings', [PipelineController::class, 'update'])->name('pipeline.update');
        Route::post('/pipeline/stages', [PipelineController::class, 'storeStage'])->name('stages.store');
        Route::put('/pipeline/stages/{stage}', [PipelineController::class, 'updateStage'])->whereNumber('stage')->name('stages.update');
        Route::post('/pipeline/stages/{stage}/move', [PipelineController::class, 'moveStage'])->whereNumber('stage')->name('stages.move');
        Route::delete('/pipeline/stages/{stage}', [PipelineController::class, 'destroyStage'])->whereNumber('stage')->name('stages.destroy');

        Route::get('/deals/create', [DealController::class, 'create'])->name('deals.create');
        Route::post('/deals', [DealController::class, 'store'])->name('deals.store');
        Route::get('/deals/export', [DealController::class, 'export'])->name('deals.export');
        Route::get('/deals/{deal}', [DealController::class, 'show'])->whereNumber('deal')->name('deals.show');
        Route::get('/deals/{deal}/edit', [DealController::class, 'edit'])->whereNumber('deal')->name('deals.edit');
        Route::put('/deals/{deal}', [DealController::class, 'update'])->whereNumber('deal')->name('deals.update');
        Route::patch('/deals/{deal}/stage', [DealController::class, 'stage'])->whereNumber('deal')->name('deals.stage');

        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');

        // Customer portal and email sync.
        Route::get('/connections', [PortalSettingsController::class, 'show'])->name('connections.show');
        Route::put('/connections/portal', [PortalSettingsController::class, 'update'])->name('connections.portal');
        Route::put('/connections/mail', [MailSyncController::class, 'update'])->name('connections.mail');
        Route::post('/connections/mail/test', [MailSyncController::class, 'test'])->middleware('throttle:mail-sync')->name('connections.mail.test');
        Route::post('/connections/mail/sync', [MailSyncController::class, 'sync'])->middleware('throttle:mail-sync')->name('connections.mail.sync');
        Route::delete('/connections/mail', [MailSyncController::class, 'destroy'])->name('connections.mail.destroy');
        Route::post('/contacts/{contact}/portal', [PortalAccessController::class, 'grant'])->whereNumber('contact')->name('contacts.portal.grant');
        Route::post('/contacts/{contact}/portal/link', [PortalAccessController::class, 'resend'])->whereNumber('contact')->middleware('throttle:portal-resend')->name('contacts.portal.link');
        Route::delete('/contacts/{contact}/portal', [PortalAccessController::class, 'revoke'])->whereNumber('contact')->name('contacts.portal.revoke');
        Route::post('/contacts/{contact}/updates', [PortalAccessController::class, 'share'])->whereNumber('contact')->name('contacts.updates.store');
        Route::put('/contacts/{contact}/email-sync', [PortalAccessController::class, 'emailSync'])->whereNumber('contact')->name('contacts.email-sync');
    });
});
