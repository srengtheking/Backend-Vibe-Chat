<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\Guest;
use App\Notifications\Activity;
use App\Repositories\CommentRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class CommentService
{
    protected CommentRepositoryInterface $commentRepository;

    protected SpamFilterService $spamFilter;

    public function __construct(CommentRepositoryInterface $commentRepository, SpamFilterService $spamFilter)
    {
        $this->commentRepository = $commentRepository;
        $this->spamFilter = $spamFilter;
    }

    public function getCommentsByPost(int $postId): Collection
    {
        return $this->commentRepository->getByPostId($postId);
    }

    public function createComment(array $data, Guest $guest): Comment
    {
        // Profanity Check
        $this->spamFilter->checkText($data['content'], 'content');

        $data['guest_id'] = $guest->id;

        $comment = $this->commentRepository->create($data);

        $url = '/posts/'.$comment->post_id;
        Activity::send($guest, $comment->post->guest, 'comments', 'commented on your post', $url);
        if ($comment->parent_id) {
            Activity::send($guest, $comment->parent->guest, 'comments', 'replied to your comment', $url);
        }
        Activity::mentions($guest, $comment->post_id, $comment->content);

        return $comment;
    }

    public function deleteComment(Comment $comment): bool
    {
        return $this->commentRepository->delete($comment);
    }

    public function getCommentById(int $id): ?Comment
    {
        return $this->commentRepository->findById($id);
    }

    public function getPaginatedComments(int $perPage = 10, ?string $search = null): LengthAwarePaginator
    {
        return $this->commentRepository->getPaginated($perPage, $search);
    }
}
