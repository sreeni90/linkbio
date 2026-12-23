<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\MembersController;
use App\Http\Controllers\Operator\DomainReviewController;
use App\Http\Controllers\Operator\OperatorController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfileDomainController;
use App\Http\Controllers\ProfileEditorController;
use App\Http\Controllers\ProfileShareController;
use App\Http\Controllers\PublicProfileController;
use App\Http\Controllers\TransferOwnershipController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Controllers\WorkspaceSettingsController;
use Illuminate\Support\Facades\Route;

// Public pages
Route::view('/', 'public.home')->name('home');

// Published creator pages. Only the live snapshot is ever read here.
Route::prefix('p/{handle}')->where(['handle' => '[A-Za-z0-9-]{3,30}'])->group(function () {
    Route::get('/', [PublicProfileController::class, 'show'])->name('public.profile');
    Route::get('/go/{key}', [PublicProfileController::class, 'go'])->where('key', '[a-z0-9]{1,16}')->name('public.go');
    Route::get('/avatar/{hash}.png', [PublicProfileController::class, 'avatar'])->where('hash', '[a-f0-9]{12}')->name('public.avatar');
    Route::get('/credit/{hash}.png', [PublicProfileController::class, 'creditLogo'])->where('hash', '[a-f0-9]{12}')->name('public.credit');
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
        Route::get('/domains', [DomainReviewController::class, 'index'])->name('domains.index');
        Route::post('/domains/{domain}/suspend', [DomainReviewController::class, 'suspend'])->whereNumber('domain')->name('domains.suspend');
        Route::post('/domains/{domain}/restore', [DomainReviewController::class, 'restore'])->whereNumber('domain')->name('domains.restore');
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

        // Agency branding: name, logo and colour in the app, credit on public pages.
        Route::get('/branding', [BrandingController::class, 'edit'])->name('branding.edit');
        Route::put('/branding', [BrandingController::class, 'update'])->name('branding.update');
        Route::post('/branding/logo', [BrandingController::class, 'logo'])->name('branding.logo.store');
        Route::get('/branding/logo', [BrandingController::class, 'showLogo'])->name('branding.logo');
        Route::delete('/branding', [BrandingController::class, 'destroy'])->name('branding.destroy');

        // LinkBio: profiles are always loaded through the current workspace.
        Route::get('/profiles', [ProfileEditorController::class, 'index'])->name('profiles.index');
        Route::post('/profiles', [ProfileEditorController::class, 'store'])->name('profiles.store');
        Route::prefix('/profiles/{profile}')->whereNumber('profile')->group(function () {
            Route::get('/', [ProfileEditorController::class, 'edit'])->name('profiles.edit');
            Route::put('/details', [ProfileEditorController::class, 'details'])->name('profiles.details');
            Route::put('/appearance', [ProfileEditorController::class, 'appearance'])->name('profiles.appearance');
            Route::post('/avatar', [ProfileEditorController::class, 'avatar'])->name('profiles.avatar.store');
            Route::get('/avatar', [ProfileEditorController::class, 'draftAvatar'])->name('profiles.avatar');
            Route::put('/links', [ProfileEditorController::class, 'links'])->name('profiles.links');
            Route::get('/preview', [ProfileEditorController::class, 'preview'])->name('profiles.preview');
            Route::post('/publish', [ProfileEditorController::class, 'publish'])->name('profiles.publish');
            Route::post('/unpublish', [ProfileEditorController::class, 'unpublish'])->name('profiles.unpublish');
            Route::delete('/', [ProfileEditorController::class, 'destroy'])->name('profiles.destroy');
            Route::get('/share', [ProfileShareController::class, 'share'])->name('profiles.share');
            Route::get('/qr.{format}', [ProfileShareController::class, 'qr'])->where('format', 'svg|png')->name('profiles.qr');
            Route::get('/stats', [ProfileShareController::class, 'stats'])->name('profiles.stats');
            Route::get('/domain', [ProfileDomainController::class, 'show'])->name('profiles.domain');
            Route::post('/domain', [ProfileDomainController::class, 'store'])->name('profiles.domain.store');
            Route::post('/domain/verify', [ProfileDomainController::class, 'verify'])->middleware('throttle:domain-checks')->name('profiles.domain.verify');
            Route::delete('/domain', [ProfileDomainController::class, 'destroy'])->name('profiles.domain.destroy');
        });
    });
});
