<?php

namespace App\Http\Controllers;

use App\Events\CommentCreated;
use App\Events\CommentDeleted;
use App\Events\CommentUpdated;
use App\Http\Requests\CreateCommentRequest;
use App\Http\Resources\CommentResource;
use App\Models\Comment;
use App\Services\CommentService;
use App\Services\SpamFilterService;
use Illuminate\Http\Request;

class CommentController extends Controller
{
    protected CommentService $commentService;

    public function __construct(CommentService $commentService)
    {
        $this->commentService = $commentService;
    }

    /**
     * Get comments for a specific post.
     */
    public function index($postId)
    {
        request()->validate(['cursor' => 'nullable|string|max:512']);
        $comments = Comment::with('guest', 'fans', 'replies')->where('post_id', $postId)->whereNull('parent_id')->latest('id')->cursorPaginate(10);

        return CommentResource::collection($comments);
    }

    /**
     * Store a comment (or nested comment).
     */
    public function store(CreateCommentRequest $request)
    {
        $guest = $request->user();
        if ($request->parent_id) {
            abort_unless(Comment::whereKey($request->parent_id)->where('post_id', $request->post_id)->whereNull('parent_id')->exists(), 422);
        }
        $comment = $this->commentService->createComment($request->validated(), $guest);

        event(new CommentCreated($comment->post_id));

        return new CommentResource($comment);
    }

    /**
     * Delete a comment.
     */
    public function update(Request $request, Comment $comment)
    {
        \Gate::authorize('update', $comment);
        $data = $request->validate(['content' => 'required|string|max:500']);
        app(SpamFilterService::class)->checkText($data['content'], 'content');
        $comment->update($data);
        event(new CommentUpdated($comment->post_id));

        return new CommentResource($comment->load('guest'));
    }

    public function like(Request $request, Comment $comment)
    {
        $comment->fans()->toggle([$request->user()->id]);
        event(new CommentUpdated($comment->post_id));

        return new CommentResource($comment->load('guest'));
    }

    public function destroy(Request $request, Comment $comment)
    {
        \Gate::authorize('delete', $comment);

        $this->commentService->deleteComment($comment);
        event(new CommentDeleted($comment->post_id));

        return response()->json(['message' => 'Comment deleted successfully.']);
    }
}
