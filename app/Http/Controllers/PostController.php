<?php

namespace App\Http\Controllers;

use App\Events\PostCreated;
use App\Events\PostDeleted;
use App\Events\PostUpdated;
use App\Events\ReactionChanged;
use App\Http\Requests\CreatePostRequest;
use App\Http\Requests\UpdatePostRequest;
use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Notifications\Activity;
use App\Services\PostService;
use Illuminate\Http\Request;

class PostController extends Controller
{
    protected PostService $postService;

    public function __construct(PostService $postService)
    {
        $this->postService = $postService;
    }

    /**
     * Display a listing of the resource (paginated).
     */
    public function index(Request $request)
    {
        $request->validate(['search' => 'nullable|string|max:100', 'per_page' => 'integer|min:1|max:50', 'cursor' => 'nullable|string|max:512']);
        $search = $request->query('search');
        if ($request->boolean('stream')) {
            return PostResource::collection(Post::with(['guest', 'likes'])->withCount('comments')->when($search, fn ($q) => $q->where('content', 'like', "%$search%"))->latest('id')->cursorPaginate(10));
        }
        $perPage = $request->query('per_page', 10);
        $posts = $this->postService->getPaginatedPosts($perPage, $search);

        return PostResource::collection($posts);
    }

    /**
     * Display a listing of trending posts.
     */
    public function trending(Request $request)
    {
        $request->validate(['limit' => 'integer|min:1|max:30']);
        $limit = $request->query('limit', 5);
        $posts = $this->postService->getTrendingPosts($limit);

        return PostResource::collection($posts);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CreatePostRequest $request)
    {
        $guest = $request->user();
        $mediaFile = $request->file('media');

        $post = $this->postService->createPost($request->only('content', 'anonymous', 'gallery'), $guest, $mediaFile);

        Activity::mentions($guest, $post->id, $post->content, $post->anonymous);
        event(new PostCreated($post->id));

        return new PostResource($post);
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $post = $this->postService->getPostById($id);
        if (! $post) {
            return response()->json(['error' => 'Post not found.'], 404);
        }

        return new PostResource($post);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdatePostRequest $request, Post $post)
    {
        \Gate::authorize('update', $post);

        $updatedPost = $this->postService->updatePost($post, $request->validated());

        event(new PostUpdated($post->id));

        return new PostResource($updatedPost);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Post $post)
    {
        \Gate::authorize('delete', $post);

        $this->postService->deletePost($post);
        event(new PostDeleted($post->id));

        return response()->json(['message' => 'Post deleted successfully.']);
    }

    /**
     * Toggle like/unlike on a post.
     */
    public function toggleLike(Request $request, Post $post)
    {
        $guest = $request->user();
        $request->validate(['reaction' => 'sometimes|nullable|in:Like,Love,Care,Haha,Wow,Sad,Angry']);
        $post = \DB::transaction(function () use ($guest, $post, $request) {
            $p = Post::lockForUpdate()->findOrFail($post->id);
            $likes = $p->likes()->where('guest_id', $guest->id);
            $type = $request->has('reaction') ? $request->reaction : ($likes->exists() ? null : 'Like');
            if ($type) {
                $p->likes()->updateOrCreate(['guest_id' => $guest->id], ['reaction' => $type]);
            } else {
                $likes->delete();
            }
            $p->update(['likes_count' => $p->likes()->count()]);

            return $p->load('guest', 'likes');
        });
        // The write has committed. Report delivery failures independently of the saved reaction.
        if ($post->likes->contains('guest_id', $guest->id)) {
            rescue(fn () => Activity::send($guest, $post->guest, 'reactions', 'reacted to your post', '/posts/'.$post->id));
        }
        rescue(fn () => event(new ReactionChanged($post->id)));

        return (new PostResource($post))->additional(['liked' => $post->likes->contains('guest_id', $guest->id), 'likes_count' => $post->likes_count]);
    }

    public function report(Request $request, Post $post)
    {
        \DB::table('post_reports')->insertOrIgnore(['guest_id' => $request->user()->id, 'post_id' => $post->id, 'created_at' => now()]);

        return response()->noContent();
    }
}
