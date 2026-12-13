<?php

use App\Http\Controllers\Businesses\BusinessController;
use App\Http\Controllers\Businesses\BusinessInsightsController;
use App\Http\Controllers\Businesses\CompetitorController;
use App\Http\Controllers\Businesses\FindingController;
use App\Http\Controllers\Businesses\OnboardingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Organizations\MemberController;
use App\Http\Controllers\Organizations\OrganizationController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Scans\ScanController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');
Route::get('/pricing', PricingController::class)->name('pricing');
Route::get('/locale/{locale}', LocaleController::class)->name('locale.switch');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Onboarding / additional organizations (no tenant required yet).
    Route::get('/organizations/create', [OrganizationController::class, 'create'])->name('organizations.create');
    Route::post('/organizations', [OrganizationController::class, 'store'])->name('organizations.store');
    Route::post('/organizations/{organization}/switch', [OrganizationController::class, 'switch'])->name('organizations.switch');
});

Route::middleware(['auth', 'verified', 'tenant'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/organizations/{organization}/settings', [OrganizationController::class, 'edit'])->name('organizations.edit');
    Route::put('/organizations/{organization}', [OrganizationController::class, 'update'])->name('organizations.update');
    Route::delete('/organizations/{organization}', [OrganizationController::class, 'destroy'])->name('organizations.destroy');

    Route::get('/organizations/{organization}/members', [MemberController::class, 'index'])->name('organizations.members.index');
    Route::post('/organizations/{organization}/members', [MemberController::class, 'store'])->name('organizations.members.store');
    Route::put('/organizations/{organization}/members/{member}', [MemberController::class, 'update'])->name('organizations.members.update');
    Route::delete('/organizations/{organization}/members/{member}', [MemberController::class, 'destroy'])->name('organizations.members.destroy');

    Route::get('/businesses', [BusinessController::class, 'index'])->name('businesses.index');
    Route::get('/businesses/create', [BusinessController::class, 'create'])->name('businesses.create');
    Route::get('/businesses/onboarding', [OnboardingController::class, 'create'])->name('businesses.onboarding.create');
    Route::get('/businesses/{business}/onboarding', [OnboardingController::class, 'edit'])->name('businesses.onboarding.edit');
    Route::get('/businesses/{business}/scans', [ScanController::class, 'index'])->name('businesses.scans.index');
    Route::get('/businesses/{business}/scans/{scan}', [ScanController::class, 'show'])->name('businesses.scans.show');
    Route::get('/businesses/{business}', [BusinessController::class, 'show'])->name('businesses.show');
    Route::get('/businesses/{business}/search', [BusinessInsightsController::class, 'search'])->name('businesses.search');
    Route::get('/businesses/{business}/website', [BusinessInsightsController::class, 'website'])->name('businesses.website');
    Route::get('/businesses/{business}/competitors', [BusinessInsightsController::class, 'competitors'])->name('businesses.competitors.index');
    Route::get('/businesses/{business}/edit', [BusinessController::class, 'edit'])->name('businesses.edit');

    Route::middleware('throttle:business-writes')->group(function () {
        Route::post('/businesses', [BusinessController::class, 'store'])->name('businesses.store');
        Route::put('/businesses/{business}', [BusinessController::class, 'update'])->name('businesses.update');
        Route::delete('/businesses/{business}', [BusinessController::class, 'destroy'])->name('businesses.destroy');
        Route::post('/businesses/{business}/competitors', [CompetitorController::class, 'store'])->name('businesses.competitors.store');
        Route::delete('/businesses/{business}/competitors/{competitor}', [CompetitorController::class, 'destroy'])->name('businesses.competitors.destroy');
        Route::post('/businesses/{business}/competitors/{competitor}/accept', [CompetitorController::class, 'accept'])->name('businesses.competitors.accept');
        Route::post('/businesses/{business}/competitors/{competitor}/dismiss', [CompetitorController::class, 'dismiss'])->name('businesses.competitors.dismiss');
        Route::post('/businesses/{business}/competitors/{competitor}/monitoring', [CompetitorController::class, 'monitoring'])->name('businesses.competitors.monitoring');
        Route::put('/businesses/{business}/findings/{finding}', [FindingController::class, 'update'])->name('businesses.findings.update');
        Route::post('/businesses/{business}/scans', [ScanController::class, 'store'])->name('businesses.scans.store');
    });
});

require __DIR__.'/auth.php';
