<?php
namespace App\Events;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Broadcasting\Channel;
abstract class FeedEvent implements ShouldBroadcast {
public string $eventId;
public function __construct(public int $postId){$this->eventId=(string)\Str::uuid();}
public function broadcastOn():array{return [new Channel('feed')];}
}
