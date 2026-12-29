<?php

namespace HuseyinFiliz\Pickem;

use Illuminate\Database\ConnectionInterface;

/**
 * Centralizes Pick'em scoring and user score recalculation logic.
 */
class PickemScoringService
{
    public function __construct(protected ConnectionInterface $db)
    {
    }

    /**
     * Update all picks and affected user scores when an event result changes.
     */
    public function updateScoresForEvent(Event $event): void
    {
        $this->db->transaction(function () use ($event) {
            $this->updatePicksForEvent($event);
            $this->updateUserScoresForEvent($event);
        });
    }

    /**
     * Bulk-update correctness flags for all picks belonging to the event.
     */
    protected function updatePicksForEvent(Event $event): void
    {
        // Reset correctness when a result is cleared or unset.
        if (null === $event->result) {
            Pick::where('event_id', $event->id)->update(['is_correct' => null]);

            return;
        }

        // Mark matching picks as correct.
        Pick::where('event_id', $event->id)
            ->where('selected_outcome', $event->result)
            ->update(['is_correct' => true]);

        // Mark non-matching picks as incorrect.
        Pick::where('event_id', $event->id)
            ->where('selected_outcome', '!=', $event->result)
            ->update(['is_correct' => false]);
    }

    /**
     * Recalculate scores for every user who submitted a pick for this event.
     */
    protected function updateUserScoresForEvent(Event $event): void
    {
        $userIds = Pick::where('event_id', $event->id)
            ->distinct()
            ->pluck('user_id');

        foreach ($userIds as $userId) {
            $this->recalculateUserScore((int) $userId);
        }
    }

    /**
     * Recalculate a user's global leaderboard score (season_id is always NULL).
     */
    public function recalculateUserScore(int $userId): void
    {
        // Aggregate finished pick statistics at the database level.
        $stats = Pick::where('user_id', $userId)
            ->selectRaw('count(*) as total, sum(case when is_correct = ? then 1 else 0 end) as correct', [true])
            ->whereNotNull('is_correct')
            ->toBase()
            ->first();

        $totalPicks = $stats ? (int) $stats->total : 0;
        $correctPicks = $stats ? (int) $stats->correct : 0;

        // Scoring rule: each correct pick awards 1 point.
        $totalPoints = $correctPicks;

        UserScore::updateOrCreate(
            [
                'user_id' => $userId,
                'season_id' => null
            ],
            [
                'total_points' => $totalPoints,
                'total_picks' => $totalPicks,
                'correct_picks' => $correctPicks
            ]
        );
    }
}
