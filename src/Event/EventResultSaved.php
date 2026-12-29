<?php

namespace HuseyinFiliz\Pickem\Event;

use Flarum\User\User;
use HuseyinFiliz\Pickem\Event;

class EventResultSaved
{
    public function __construct(
        public Event $event,
        public ?User $actor = null
    ) {
    }
}
