<?php

use App\Http\Controllers\Ai\ConversationAttachmentController;
use App\Http\Controllers\Ai\PublicChatController;
use Illuminate\Support\Facades\Route;

// ai module routes (web middleware).

// Public website chat (JSON). Conversation endpoints need the uuid AND the X-Chat-Token header.
Route::prefix('chat-asistent')->name('ai.chat.')->group(function (): void {
    Route::get('config', [PublicChatController::class, 'config'])->name('config');
    Route::post('conversatii', [PublicChatController::class, 'start'])->name('start');

    Route::prefix('conversatii/{uuid}')->whereUuid('uuid')->group(function (): void {
        Route::post('mesaje', [PublicChatController::class, 'message'])->name('message');
        Route::get('mesaje', [PublicChatController::class, 'poll'])->name('poll');
        Route::post('fotografie', [PublicChatController::class, 'photo'])->name('photo');
        Route::post('operator', [PublicChatController::class, 'handoff'])->name('handoff');
        Route::post('contact', [PublicChatController::class, 'contact'])->name('contact');
    });
});

// Staff-only download of chat photos (permission checked in the controller).
Route::get('admin/ai/atasamente/{attachment}', ConversationAttachmentController::class)
    ->whereNumber('attachment')
    ->name('ai.attachments.show');
