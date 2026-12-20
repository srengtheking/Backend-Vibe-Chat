<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\ChatMessageController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\DirectMessageController;
use App\Http\Controllers\GroupChatController;
use App\Http\Controllers\GuestController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\PostController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

// Public Endpoints
Route::get('/health', function () {
    return response()->json(['status' => 'alive', 'timestamp' => now()]);
});
Route::post('/guest', [GuestController::class, 'store'])->middleware('throttle:10,1,register');
Route::post('/login', [GuestController::class, 'login'])->middleware('throttle:10,1,signin');

// Deployment helper routes (accessible via /api/deploy/{action})
Route::get('/deploy/{action}', function ($action) {
    if (! request()->user('sanctum')?->is_admin) {
        return response('Administrator access required.', 403);
    }

    try {
        switch ($action) {
            case 'migrate':
                Artisan::call('migrate', ['--force' => true]);
                break;
            case 'storage-link':
                Artisan::call('storage:link');
                break;
            case 'cache':
                Artisan::call('config:cache');
                Artisan::call('route:cache');
                Artisan::call('view:cache');
                break;
            case 'clear':
                Artisan::call('optimize:clear');
                break;
            default:
                return 'Unknown action. Available actions: migrate, storage-link, cache, clear';
        }

        return "Action '$action' executed successfully:\n\n".Artisan::output();
    } catch (Exception $e) {
        return "Error executing '$action':\n\n".$e->getMessage();
    }
});

// Authenticated Endpoints (Sanctum)
Route::middleware(['auth:sanctum', 'can:participate'])->group(function () {
    // Register Broadcast Routes under /api/broadcasting/auth
    Broadcast::routes(['middleware' => ['auth:sanctum']]);
    Route::get('calls/ice', [\App\Http\Controllers\CallController::class, 'ice'])->middleware('throttle:30,1,ice');
    Route::post('calls/{recipient}', \App\Http\Controllers\CallController::class)->middleware('throttle:30,1,calls');
    Route::get('push/key', fn () => ['key' => config('services.vapid.privateKey') ? config('services.vapid.publicKey') : null]);

    Route::controller(InboxController::class)->middleware('throttle:120,1,inbox')->group(function () {
        Route::get('notifications', 'index');
        Route::get('notifications/unread-count', 'count');
        Route::post('notifications/{id}/read', 'read')->whereUuid('id');
        Route::post('notifications/read-all', 'all');
        Route::match(['get', 'put'], 'notifications/settings', 'settings');
        Route::post('push/subscribe', 'push');
        Route::patch('push/visibility', 'push');
        Route::delete('push/unsubscribe', 'push');
    });
    // Guest Profile
    Route::get('/guest', [GuestController::class, 'show']);
    Route::put('/guest', [GuestController::class, 'update']);

    // Posts
    Route::get('/posts', [PostController::class, 'index']);
    Route::get('/posts/trending', [PostController::class, 'trending']);
    Route::post('/posts', [PostController::class, 'store'])->middleware('throttle:10,1,post');
    Route::get('/posts/{id}', [PostController::class, 'show'])->whereNumber('id');
    Route::put('/posts/{post}', [PostController::class, 'update']);
    Route::delete('/posts/{post}', [PostController::class, 'destroy']);
    Route::post('/posts/{post}/like', [PostController::class, 'toggleLike'])->middleware('throttle:60,1,react');
    Route::post('/posts/{post}/report', [PostController::class, 'report'])->middleware('throttle:10,1,report');

    // Comments
    Route::get('/comments/{postId}', [CommentController::class, 'index'])->whereNumber('postId');
    Route::post('/comments', [CommentController::class, 'store'])->middleware('throttle:30,1,comment');
    Route::put('/comments/{comment}', [CommentController::class, 'update'])->middleware('throttle:30,1,edit');
    Route::post('/comments/{comment}/like', [CommentController::class, 'like'])->middleware('throttle:60,1,clike');
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy']);

    // Chat room messages
    Route::get('/messages', [ChatMessageController::class, 'index']);
    Route::post('/messages', [ChatMessageController::class, 'store']);
    Route::put('/messages/{message}', [ChatMessageController::class, 'update']);
    Route::delete('/messages/{message}', [ChatMessageController::class, 'destroy']);
    Route::post('/messages/{message}/pin', [ChatMessageController::class, 'pin']);
    Route::delete('/messages/{message}/pin', [ChatMessageController::class, 'unpin']);

    // Group Chats
    Route::get('/groups', [GroupChatController::class, 'index']);
    Route::post('/groups', [GroupChatController::class, 'store']);
    Route::post('/groups/{groupId}/join', [GroupChatController::class, 'join']);
    Route::get('/groups/{group}/requests', [GroupChatController::class, 'getRequests']);
    Route::post('/groups/{group}/requests/{request}/handle', [GroupChatController::class, 'handleRequest']);

    // Direct Messages
    Route::match(['put', 'delete', 'post'], '/direct-messages/{message}/action', [DirectMessageController::class, 'action'])->middleware('throttle:60,1,dm');
    Route::get('/direct-messages/conversations', [DirectMessageController::class, 'conversations']);
    Route::get('/direct-messages/{receiverId}', [DirectMessageController::class, 'index']);
    Route::post('/direct-messages', [DirectMessageController::class, 'store']);

    // Public Profiles
    Route::get('/people', [GuestController::class, 'search'])->middleware('throttle:60,1,search');
    Route::get('/guests/{id}', [GuestController::class, 'getPublicProfile']);
    Route::get('/guests/{id}/posts', [GuestController::class, 'getPublicPosts']);

    // Admin Promotion & Dashboard
    Route::post('/admin/auth', [AdminController::class, 'auth'])->middleware('throttle:5,1,admin');
    Route::get('/admin/stats', [AdminController::class, 'stats']);
    Route::get('/admin/posts', [AdminController::class, 'posts']);
    Route::get('/admin/comments', [AdminController::class, 'comments']);
});
