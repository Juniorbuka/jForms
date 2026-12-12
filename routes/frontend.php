<?php

use Illuminate\Support\Facades\Route;
use Jevo\JForms\Http\Middleware\CheckSubmissionPayload;
use Jevo\JForms\Http\Controllers\SubmissionController;

Route::middleware([CheckSubmissionPayload::class, 'web'])->post('/jforms/{form}', [SubmissionController::class, 'store'])
    ->where('form', '[A-Za-z0-9_-]+')
    ->name('jForms.submit');

Route::middleware(['web'])->get('/jforms/{form}/token', [SubmissionController::class, 'token'])
    ->where('form', '[A-Za-z0-9_-]+')
    ->name('jForms.token');

