<?php

namespace App\Providers;

use App\Models\ChatMessage;
use App\Models\DirectMessage;
use App\Models\Guest;
use App\Policies\MessagePolicy;
use App\Repositories\ChatRepository;
use App\Repositories\ChatRepositoryInterface;
use App\Repositories\CommentRepository;
use App\Repositories\CommentRepositoryInterface;
use App\Repositories\GroupChatRepository;
use App\Repositories\GroupChatRepositoryInterface;
use App\Repositories\GuestRepository;
use App\Repositories\GuestRepositoryInterface;
use App\Repositories\PostRepository;
use App\Repositories\PostRepositoryInterface;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Minishlink\WebPush\WebPush;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(WebPush::class, fn () => new WebPush(['VAPID' => config('services.vapid')], [], new Client(['timeout' => 10, 'allow_redirects' => false])));
        $this->app->bind(
            GuestRepositoryInterface::class,
            GuestRepository::class
        );
        $this->app->bind(
            PostRepositoryInterface::class,
            PostRepository::class
        );
        $this->app->bind(
            CommentRepositoryInterface::class,
            CommentRepository::class
        );
        $this->app->bind(
            ChatRepositoryInterface::class,
            ChatRepository::class
        );
        $this->app->bind(
            GroupChatRepositoryInterface::class,
            GroupChatRepository::class
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(DirectMessage::class, MessagePolicy::class);
        Gate::define('participate', fn ($user) => $user instanceof Guest);
        Gate::policy(ChatMessage::class, MessagePolicy::class);
    }
}
