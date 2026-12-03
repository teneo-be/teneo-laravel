<?php

use Illuminate\Support\Facades\Route;
use Teneo\Laravel\Webhook\WebhookController;

Route::post('webhook', WebhookController::class)->name('teneo.webhook');
