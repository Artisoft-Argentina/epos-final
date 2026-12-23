<?php

use App\Http\Controllers\MercadoPagoWebhookController;
use App\Http\Controllers\TelegramWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/telegram/webhook/admin', [TelegramWebhookController::class, 'handleAdmin']);
Route::post('/telegram/webhook/vendedor', [TelegramWebhookController::class, 'handleVendedor']);

Route::post('/mercadopago/webhook', MercadoPagoWebhookController::class)->name('mercadopago.webhook');
