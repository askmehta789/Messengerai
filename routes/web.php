<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FollowupTrainingController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TrainingController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

// Meta webhook (public, verified by signature).
Route::get('/webhook/meta', [WebhookController::class, 'verify'])->name('webhook.verify');
Route::post('/webhook/meta', [WebhookController::class, 'receive'])->name('webhook.receive');

// Public privacy policy and data deletion instructions for Meta App Review.
Route::view('/privacy', 'privacy')->name('privacy');

// Public checkout form a customer fills in from a link the AI sends them in Messenger.
Route::get('/checkout/{token}', [CheckoutController::class, 'show'])->name('checkout.show');
Route::post('/checkout/{token}', [CheckoutController::class, 'store'])->name('checkout.store');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);

    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.update');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Dashboard: the landing page, an overview across inbox activity and orders.
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Inbox: everyone, limited to the pages they can access.
    Route::get('/inbox', [InboxController::class, 'index'])->name('inbox');
    Route::get('/inbox/conversations', [InboxController::class, 'conversations']);
    Route::get('/inbox/phones/export', [InboxController::class, 'exportPhones'])->name('inbox.phones.export');
    Route::middleware('can:access-conversation,conversation')
        ->prefix('/inbox/conversations/{conversation}')
        ->group(function () {
            Route::get('/messages', [InboxController::class, 'messages']);
            Route::post('/read', [InboxController::class, 'read']);
            Route::post('/reply', [InboxController::class, 'reply']);
            Route::post('/suggest', [InboxController::class, 'suggest']);
            Route::get('/products', [InboxController::class, 'products']);
            Route::post('/product-media', [InboxController::class, 'sendProductMedia']);
            Route::post('/upload', [InboxController::class, 'upload']);
            Route::get('/orders', [OrderController::class, 'forConversation']);
            Route::post('/orders', [OrderController::class, 'storeFromConversation']);
            Route::patch('/', [InboxController::class, 'update']);
        });

    // Comments: everyone, limited to their pages (deleting is admin-only).
    Route::get('/comments', [CommentController::class, 'index'])->name('comments.index');
    Route::get('/comments/poll', [CommentController::class, 'poll'])->name('comments.poll');
    Route::middleware('can:access-comment,comment')->prefix('/comments/{comment}')->name('comments.')->group(function () {
        Route::post('/reply', [CommentController::class, 'reply'])->name('reply');
        Route::post('/private', [CommentController::class, 'privateReply'])->name('private');
        Route::post('/suggest', [CommentController::class, 'suggest'])->name('suggest');
        Route::post('/hide', [CommentController::class, 'hide'])->name('hide');
        Route::post('/status', [CommentController::class, 'status'])->name('status');
        Route::delete('/', [CommentController::class, 'destroy'])->name('destroy');
    });

    // Orders: everyone, limited to their pages (deleting is admin-only).
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/export', [OrderController::class, 'export'])->name('orders.export');
    Route::get('/orders/new', [OrderController::class, 'create'])->name('orders.create');
    Route::post('/orders', [OrderController::class, 'store'])->name('orders.store');
    Route::get('/orders/{order}', [OrderController::class, 'edit'])->name('orders.edit');
    Route::put('/orders/{order}', [OrderController::class, 'update'])->name('orders.update');
    Route::patch('/orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.status');
    Route::delete('/orders/{order}', [OrderController::class, 'destroy'])->name('orders.destroy');

    // Products: everyone; agents only for their own pages.
    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/products/new', [ProductController::class, 'create'])->name('products.create');
    Route::post('/products', [ProductController::class, 'store'])->name('products.store');
    Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
    Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
    Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
    Route::delete('/product-media/{media}', [ProductController::class, 'destroyMedia'])->name('products.media.destroy');

    // Admin only.
    Route::middleware('admin')->group(function () {
        Route::get('/pages', [PageController::class, 'index'])->name('pages.index');
        Route::get('/pages/connect', [PageController::class, 'connect'])->name('pages.connect');
        Route::get('/pages/callback', [PageController::class, 'callback'])->name('pages.callback');
        Route::get('/pages/diagnostics', [PageController::class, 'diagnostics'])->name('pages.diagnostics');
        Route::patch('/pages/{page}', [PageController::class, 'update'])->name('pages.update');
        Route::post('/pages/{page}/resubscribe', [PageController::class, 'resubscribe'])->name('pages.resubscribe');
        Route::delete('/pages', [PageController::class, 'bulkDestroy'])->name('pages.bulk-destroy');
        Route::delete('/pages/{page}', [PageController::class, 'destroy'])->name('pages.destroy');

        Route::get('/settings', [SettingsController::class, 'edit'])->name('settings');
        Route::post('/settings', [SettingsController::class, 'update']);
        Route::post('/settings/test', [SettingsController::class, 'test'])->name('settings.test');

        Route::get('/training', [TrainingController::class, 'index'])->name('training');
        Route::post('/training/chat', [TrainingController::class, 'chat'])->name('training.chat');
        Route::post('/training/examples', [TrainingController::class, 'storeExample'])->name('training.examples.store');
        Route::delete('/training/examples/{example}', [TrainingController::class, 'destroyExample'])->name('training.examples.destroy');
        Route::get('/training/followups', [FollowupTrainingController::class, 'index'])->name('training.followups');
        Route::post('/training/followups/rules', [FollowupTrainingController::class, 'rules'])->name('training.followups.rules');
        Route::patch('/training/followups/switch', [FollowupTrainingController::class, 'toggle'])->name('training.followups.switch');
        Route::post('/training/followups/{message}', [FollowupTrainingController::class, 'store'])->name('training.followups.store');
        Route::post('/training/followups/{message}/preview', [FollowupTrainingController::class, 'preview'])->name('training.followups.preview');

        Route::get('/team', [TeamController::class, 'index'])->name('team.index');
        Route::post('/team', [TeamController::class, 'store'])->name('team.store');
        Route::get('/team/{user}/edit', [TeamController::class, 'edit'])->name('team.edit');
        Route::put('/team/{user}', [TeamController::class, 'update'])->name('team.update');
        Route::delete('/team/{user}', [TeamController::class, 'destroy'])->name('team.destroy');

        Route::get('/groups', [GroupController::class, 'index'])->name('groups.index');
        Route::post('/groups', [GroupController::class, 'store'])->name('groups.store');
        Route::get('/groups/{group}/edit', [GroupController::class, 'edit'])->name('groups.edit');
        Route::put('/groups/{group}', [GroupController::class, 'update'])->name('groups.update');
        Route::patch('/groups/{group}/ai', [GroupController::class, 'toggleAi'])->name('groups.ai');
        Route::delete('/groups/{group}', [GroupController::class, 'destroy'])->name('groups.destroy');
    });
});
