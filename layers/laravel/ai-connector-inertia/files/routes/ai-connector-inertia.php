<?php

declare(strict_types=1);

use App\Infrastructure\Http\Controllers\AiConnector\ConnectedAssistantsController;
use App\Infrastructure\Http\Middleware\EnsureAiConnectorEnabled;
use Illuminate\Support\Facades\Route;

// The page "Connected assistants": signed-in users only, and a 404 while the global switch is off.
Route::middleware(['web', EnsureAiConnectorEnabled::class, 'auth'])->group(function (): void {
    Route::get('connected-assistants', [ConnectedAssistantsController::class, 'index'])->name('ai-connector.assistants.index');
    Route::delete('connected-assistants/{userId}/{clientId}', [ConnectedAssistantsController::class, 'revoke'])
        ->whereNumber('userId')
        ->name('ai-connector.assistants.revoke');
});
