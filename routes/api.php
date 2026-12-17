<?php

use Illuminate\Support\Facades\Route;

// REST API v1 (prefix /api/v1). Module owners append their endpoints in clearly marked sections.

/*
|--------------------------------------------------------------------------
| CRM (owner: CRM team) – authenticated with hashed personal tokens (Authorization: Bearer …)
|--------------------------------------------------------------------------
| Documentation: docs/API_DOCUMENTATION.md
*/
Route::middleware(['crm.api', 'throttle:crm-api'])->name('api.v1.')->group(function (): void {
    Route::get('leads', [\App\Http\Controllers\Crm\Api\LeadController::class, 'index'])->name('leads.index');
    Route::post('leads', [\App\Http\Controllers\Crm\Api\LeadController::class, 'store'])->name('leads.store');
    Route::get('leads/{lead}', [\App\Http\Controllers\Crm\Api\LeadController::class, 'show'])->whereNumber('lead')->name('leads.show');
    Route::patch('leads/{lead}/stage', [\App\Http\Controllers\Crm\Api\LeadController::class, 'updateStage'])->whereNumber('lead')->name('leads.stage');

    Route::get('customers', [\App\Http\Controllers\Crm\Api\ReadController::class, 'customers'])->name('customers.index');
    Route::get('customers/{customer}', [\App\Http\Controllers\Crm\Api\ReadController::class, 'customer'])->whereNumber('customer')->name('customers.show');
    Route::get('vehicles', [\App\Http\Controllers\Crm\Api\ReadController::class, 'vehicles'])->name('vehicles.index');
    Route::get('vehicles/{vehicle}', [\App\Http\Controllers\Crm\Api\ReadController::class, 'vehicle'])->whereNumber('vehicle')->name('vehicles.show');
    Route::get('quotes', [\App\Http\Controllers\Crm\Api\ReadController::class, 'quotes'])->name('quotes.index');
    Route::get('quotes/{quote}', [\App\Http\Controllers\Crm\Api\ReadController::class, 'quote'])->whereNumber('quote')->name('quotes.show');
    Route::get('claims', [\App\Http\Controllers\Crm\Api\ReadController::class, 'claims'])->name('claims.index');
    Route::get('claims/{claim}', [\App\Http\Controllers\Crm\Api\ReadController::class, 'claim'])->whereNumber('claim')->name('claims.show');

    Route::get('appointments', [\App\Http\Controllers\Crm\Api\AppointmentController::class, 'index'])->name('appointments.index');
    Route::post('appointments', [\App\Http\Controllers\Crm\Api\AppointmentController::class, 'store'])->name('appointments.store');
});
