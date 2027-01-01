<?php

use App\Http\Controllers\JournalController;
use App\Http\Middleware\EscapeLettersFromOldPages;
use App\Http\Controllers\PublicProfileController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\ProfileController;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\CircularController;
use App\Http\Controllers\CorrespondenceController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\UserSearchController;
use App\Http\Controllers\UserDirectoryController;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('correspondence.index');
    }

    return view('welcome');
});

Route::get('/about', function () {
    $statsPath = public_path('build/about-stats.json');

    return view('about', [
        'buildStats' => File::exists($statsPath) ? File::json($statsPath) : null,
        'deliveredCount' => Message::whereNull('journal_date')->delivered()->sent()->count(),
        'inTransitCount' => Message::sent()->undelivered()->count(),
        // Members who finished onboarding — the same definition the directory uses.
        'memberCount' => User::whereNotNull('name')->count(),
    ]);
})->name('about');
Route::view('/schedule', 'schedule')->name('schedule');
Route::view('/faq', 'faq')->name('faq');
Route::view('/privacy', 'privacy')->name('privacy');
// Pinged by the compose page so a long letter doesn't outlive its CSRF token.
Route::get('/csrf-token', fn () => response()->json(['token' => csrf_token()]))->name('csrf-token');
Route::get('/u/{username}', [PublicProfileController::class, 'show'])->name('profile.public');
Route::get('/profile/delete/{user}', [ProfileController::class, 'confirmDestroy'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('profile.destroy.confirm');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/profile/export', [ProfileController::class, 'export'])->name('profile.export');
    
    Route::patch('/profile/journal', [JournalController::class, 'preference'])->name('journal.preference');
    Route::controller(JournalController::class)->middleware('can:journal')->prefix('journal')->name('journal.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/days', 'days')->name('days');
        Route::put('/title', 'title')->name('title');
        Route::middleware(EscapeLettersFromOldPages::class)->group(function () {
            Route::post('/', 'store')->name('store');
            Route::put('/{entry}', 'store')->name('update');
        });
        Route::delete('/{entry}', 'destroy')->name('destroy');
    });

    Route::get('/correspondence', [CorrespondenceController::class, 'index'])->name('correspondence.index');
    Route::get('/correspondence/{person}', [CorrespondenceController::class, 'show'])->name('correspondence.show');


    Route::controller(CircularController::class)->prefix('circulars')->name('circulars.')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{circular}', 'show')->name('show');
        Route::post('/{circular}/members', 'addMember')->middleware('throttle:60,1')->name('members.store');
        Route::delete('/{circular}/membership', 'leave')->name('leave');
    });

    Route::get('/messages/drafts', [MessageController::class, 'drafts'])->name('messages.drafts');
    Route::get('/messages/create', [MessageController::class, 'create'])->name('messages.create');
    Route::get('/messages/{message}/edit', [MessageController::class, 'edit'])->name('messages.edit');
    Route::post('/messages', [MessageController::class, 'store'])->middleware(EscapeLettersFromOldPages::class)->name('messages.store');
    Route::middleware(['throttle:120,1', EscapeLettersFromOldPages::class])->group(function () {
        Route::post('/messages/autosave', [MessageController::class, 'autosaveStore'])->name('messages.autosave.store');
        Route::put('/messages/{message}/autosave', [MessageController::class, 'autosaveUpdate'])->name('messages.autosave.update');
    });
    Route::put('/messages/{message}', [MessageController::class, 'update'])->middleware(EscapeLettersFromOldPages::class)->name('messages.update');
    Route::delete('/messages/{message}', [MessageController::class, 'destroy'])->name('messages.destroy');
    Route::get('/messages/{message}/download/{format}', [MessageController::class, 'download'])
        ->whereIn('format', ['pdf', 'txt'])
        ->name('messages.download');

    Route::get('/users/search', UserSearchController::class)->name('users.search');
    Route::get('/directory', [UserDirectoryController::class, 'index'])->name('directory.index');

    Route::get('/feedback', [FeedbackController::class, 'create'])->name('feedback.create');
    Route::post('/feedback', [FeedbackController::class, 'store'])->name('feedback.store');
});

require __DIR__.'/auth.php';
