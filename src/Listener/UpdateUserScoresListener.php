<?php

namespace HuseyinFiliz\Pickem\Listener;

use HuseyinFiliz\Pickem\Event\EventResultSaved;
use HuseyinFiliz\Pickem\Job\ProcessEventResultsJob;
use Illuminate\Contracts\Bus\Dispatcher;

class UpdateUserScoresListener
{
    public function __construct(protected Dispatcher $bus)
    {
    }

    public function handle(EventResultSaved $event): void
    {
        if ($event->event->isFinished() && null !== $event->event->result) {
            $this->bus->dispatch(new ProcessEventResultsJob($event->event->id));
        }
    }
}
