<?php

namespace HuseyinFiliz\Pickem\Tests\Integration;

use Carbon\Carbon;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use HuseyinFiliz\Pickem\Event;
use HuseyinFiliz\Pickem\Pick;
use HuseyinFiliz\Pickem\Season;
use HuseyinFiliz\Pickem\Team;
use HuseyinFiliz\Pickem\UserScore;
use HuseyinFiliz\Pickem\Week;
use PHPUnit\Framework\Attributes\Test;

class PickemApiTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->extension('huseyinfiliz-pickem');
        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'other', 'email' => 'other@machine.local', 'password' => 'too-obscure', 'is_email_confirmed' => 1]
            ],
            Team::class => [
                ['id' => 1, 'name' => 'Home', 'slug' => 'home'],
                ['id' => 2, 'name' => 'Away', 'slug' => 'away']
            ],
            Season::class => [
                ['id' => 1, 'name' => 'Season 1', 'slug' => 'season-1', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']
            ],
            Week::class => [
                ['id' => 1, 'name' => 'Week 1', 'season_id' => 1, 'week_number' => 1, 'start_date' => '2026-01-01', 'end_date' => '2026-01-07']
            ],
            Event::class => [[
                'id' => 1,
                'week_id' => 1,
                'home_team_id' => 1,
                'away_team_id' => 2,
                'match_date' => Carbon::now()->addDays(2),
                'cutoff_date' => Carbon::now()->addDay(),
                'allow_draw' => true
            ]],
            'group_permission' => [
                ['permission' => 'pickem.view', 'group_id' => 2],
                ['permission' => 'pickem.makePicks', 'group_id' => 3]
            ]
        ]);
    }

    private function api(string $method, string $path, ?int $actor = 1, array $attributes = [])
    {
        $options = [];
        if (null !== $actor) {
            $options['authenticatedAs'] = $actor;
        }
        if (! in_array($method, ['GET', 'DELETE'], true)) {
            $options['json'] = ['data' => ['attributes' => $attributes]];
        }

        $request = $this->request($method, '/api'.$path, $options);
        if (null === $actor && 'GET' !== $method) {
            $request = $this->requestWithCsrfToken($request);
        }
        $queryString = $request->getUri()->getQuery();
        if ('' !== $queryString) {
            parse_str($queryString, $queryParams);
            $request = $request->withQueryParams($queryParams);
        }

        return $this->send($request);
    }

    #[Test]
    public function eventsSerializeTeamsFilterAndPaginate(): void
    {
        $response = $this->api('GET', '/pickem-events?page[limit]=1&filter[week]=1,null&filter[status]=scheduled&filter[team]=1');
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $payload = json_decode((string) $response->getBody(), true);
        $this->assertTrue($payload['data'][0]['attributes']['canPick']);
        $this->assertSame('pickem-teams', $payload['data'][0]['relationships']['homeTeam']['data']['type']);
        $this->assertCount(3, $payload['included']);
        $this->assertSame(1, $payload['meta']['total']);
        $this->assertSame(1, $payload['meta']['page']['total']);
    }

    #[Test]
    public function memberCanPickAndListNestedIncludes(): void
    {
        $response = $this->api('POST', '/pickem-picks', 2, ['eventId' => 1, 'selectedOutcome' => 'home']);
        $this->assertSame(201, $response->getStatusCode(), (string) $response->getBody());

        // Default includes include both pickem-events and users.
        $defaultResponse = $this->api('GET', '/pickem-picks', 2);
        $this->assertSame(200, $defaultResponse->getStatusCode(), (string) $defaultResponse->getBody());
        $defaultPayload = json_decode((string) $defaultResponse->getBody(), true);
        $this->assertCount(1, $defaultPayload['data']);
        $this->assertSame(1, $defaultPayload['meta']['total']);
        $defaultIncludedTypes = array_column($defaultPayload['included'], 'type');
        $this->assertContains('pickem-events', $defaultIncludedTypes);
        $this->assertContains('users', $defaultIncludedTypes);

        // Explicit includes return nested teams.
        $explicitResponse = $this->api('GET', '/pickem-picks?include=event,event.homeTeam,event.awayTeam', 2);
        $this->assertSame(200, $explicitResponse->getStatusCode(), (string) $explicitResponse->getBody());
        $explicitPayload = json_decode((string) $explicitResponse->getBody(), true);
        $this->assertCount(1, $explicitPayload['data']);
        $explicitIncludedTypes = array_column($explicitPayload['included'], 'type');
        $this->assertContains('pickem-events', $explicitIncludedTypes);
        $this->assertContains('pickem-teams', $explicitIncludedTypes);
    }

    #[Test]
    public function resultsScorePicksAndSendNotifications(): void
    {
        $this->api('POST', '/pickem-picks', 2, ['eventId' => 1, 'selectedOutcome' => 'home']);
        $response = $this->api('POST', '/pickem-events/1/result', 1, ['homeScore' => 2, 'awayScore' => 1]);
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertTrue(Pick::where('user_id', 2)->firstOrFail()->is_correct);
        $this->assertEquals(1, UserScore::where('user_id', 2)->firstOrFail()->total_points);
        $this->assertTrue($this->database()->table('notifications')->where('type', 'pickem_event_result')->where('user_id', 2)->exists());
        $this->assertSame(422, $this->api('POST', '/pickem-picks', 2, ['eventId' => 1, 'selectedOutcome' => 'away'])->getStatusCode());
    }

    #[Test]
    public function updatingEventScoresTriggersResultEventScoringAndNotifications(): void
    {
        $this->api('POST', '/pickem-picks', 2, ['eventId' => 1, 'selectedOutcome' => 'away']);
        $response = $this->api('PATCH', '/pickem-events/1', 1, ['homeScore' => 0, 'awayScore' => 3]);
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $payload = json_decode((string) $response->getBody(), true);
        $this->assertSame('away', $payload['data']['attributes']['result']);
        $this->assertSame('finished', $payload['data']['attributes']['status']);
        $this->assertTrue(Pick::where('user_id', 2)->firstOrFail()->is_correct);
        $this->assertEquals(1, UserScore::where('user_id', 2)->firstOrFail()->total_points);
        $this->assertTrue($this->database()->table('notifications')->where('type', 'pickem_event_result')->where('user_id', 2)->exists());
    }

    #[Test]
    public function membersCannotManageAndInvalidMatchesAreRejected(): void
    {
        $this->assertSame(403, $this->api('POST', '/pickem-teams', 2, ['name' => 'Denied'])->getStatusCode());
        $response = $this->api('POST', '/pickem-events', 1, [
            'homeTeamId' => 1,
            'awayTeamId' => 1,
            'matchDate' => Carbon::now()->addDays(2)->toIso8601String(),
            'cutoffDate' => Carbon::now()->addDay()->toIso8601String()
        ]);
        $this->assertSame(422, $response->getStatusCode());
    }

    #[Test]
    public function partialMatchUpdatesPreserveValidationContext(): void
    {
        $response = $this->api('PATCH', '/pickem-events/1', 1, ['allowDraw' => false]);
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $payload = json_decode((string) $response->getBody(), true);
        $this->assertFalse($payload['data']['attributes']['allowDraw']);
        $this->assertSame(422, $this->api('POST', '/pickem-picks', 2, ['eventId' => 1, 'selectedOutcome' => 'draw'])->getStatusCode());
    }

    #[Test]
    public function teamCrudValidatesLogoUrlAutoSlugPartialPatchAndDeleteInUse(): void
    {
        // Reject invalid logoPath URL.
        $invalid = $this->api('POST', '/pickem-teams', 1, ['name' => 'Invalid Logo', 'logoPath' => 'not-a-url']);
        $this->assertSame(422, $invalid->getStatusCode(), (string) $invalid->getBody());

        // Auto-generate slug and accept valid URL.
        $created = $this->api('POST', '/pickem-teams', 1, ['name' => 'New Club', 'logoPath' => 'https://example.com/logo.png']);
        $this->assertSame(201, $created->getStatusCode(), (string) $created->getBody());
        $createdPayload = json_decode((string) $created->getBody(), true);
        $teamId = $createdPayload['data']['id'];
        $this->assertSame('new-club', $createdPayload['data']['attributes']['slug']);
        $this->assertSame('https://example.com/logo.png', $createdPayload['data']['attributes']['logoPath']);

        // Partial PATCH updates name and clears logoPath with empty string.
        $patched = $this->api('PATCH', "/pickem-teams/{$teamId}", 1, ['name' => 'Updated Club', 'logoPath' => '']);
        $this->assertSame(200, $patched->getStatusCode(), (string) $patched->getBody());
        $patchedPayload = json_decode((string) $patched->getBody(), true);
        $this->assertSame('Updated Club', $patchedPayload['data']['attributes']['name']);
        $this->assertNull($patchedPayload['data']['attributes']['logoPath']);

        // Deleting a team referenced by an event returns 422.
        $this->assertSame(422, $this->api('DELETE', '/pickem-teams/1', 1)->getStatusCode());
        // Deleting an unused team succeeds.
        $this->assertSame(204, $this->api('DELETE', "/pickem-teams/{$teamId}", 1)->getStatusCode());
    }

    #[Test]
    public function seasonCrudAcceptsYmdDatesValidatesRangeAndPreventsDeleteInUse(): void
    {
        $invalidRange = $this->api('POST', '/pickem-seasons', 1, [
            'name' => 'Bad Range',
            'startDate' => '2026-10-01',
            'endDate' => '2026-09-01'
        ]);
        $this->assertSame(422, $invalidRange->getStatusCode(), (string) $invalidRange->getBody());

        $created = $this->api('POST', '/pickem-seasons', 1, [
            'name' => 'Winter Cup',
            'startDate' => '2026-11-01',
            'endDate' => '2026-12-15'
        ]);
        $this->assertSame(201, $created->getStatusCode(), (string) $created->getBody());
        $seasonId = json_decode((string) $created->getBody(), true)['data']['id'];

        $this->assertSame(422, $this->api('DELETE', '/pickem-seasons/1', 1)->getStatusCode());
        $this->assertSame(204, $this->api('DELETE', "/pickem-seasons/{$seasonId}", 1)->getStatusCode());
    }

    #[Test]
    public function weekCrudFiltersBySeasonAndPreventsDeleteInUse(): void
    {
        $created = $this->api('POST', '/pickem-weeks', 1, ['name' => 'Week 2', 'seasonId' => 1, 'weekNumber' => 2]);
        $this->assertSame(201, $created->getStatusCode(), (string) $created->getBody());
        $weekId = json_decode((string) $created->getBody(), true)['data']['id'];

        $unassigned = $this->api('POST', '/pickem-weeks', 1, ['name' => 'Unassigned Week', 'seasonId' => null, 'weekNumber' => 3]);
        $this->assertSame(201, $unassigned->getStatusCode(), (string) $unassigned->getBody());

        $filtered = $this->api('GET', '/pickem-weeks?filter[season]=1', 1);
        $this->assertSame(200, $filtered->getStatusCode(), (string) $filtered->getBody());
        $this->assertCount(2, json_decode((string) $filtered->getBody(), true)['data']);

        $this->assertSame(422, $this->api('DELETE', '/pickem-weeks/1', 1)->getStatusCode());
        $this->assertSame(204, $this->api('DELETE', "/pickem-weeks/{$weekId}", 1)->getStatusCode());
    }

    #[Test]
    public function legacyPublicFilterRoutesAllowGuestsWithViewPermission(): void
    {
        foreach (['/pickem-public-seasons', '/pickem-public-teams', '/pickem-public-weeks'] as $path) {
            $response = $this->api('GET', $path, null);
            $this->assertSame(200, $response->getStatusCode(), $path.': '.(string) $response->getBody());
        }
    }

    #[Test]
    public function legacyPublicFilterRoutesDenyGuestsWithoutViewPermission(): void
    {
        $this->database()->table('group_permission')->where('permission', 'pickem.view')->delete();
        foreach (['/pickem-public-seasons', '/pickem-public-teams', '/pickem-public-weeks'] as $path) {
            $response = $this->api('GET', $path, null);
            $this->assertSame(403, $response->getStatusCode(), $path.': '.(string) $response->getBody());
        }
    }

    #[Test]
    public function leaderboardRanksAndReturnsTotalMeta(): void
    {
        $this->prepareDatabase([
            UserScore::class => [
                ['user_id' => 2, 'season_id' => null, 'total_points' => 5, 'total_picks' => 8, 'correct_picks' => 5],
                ['user_id' => 3, 'season_id' => null, 'total_points' => 9, 'total_picks' => 10, 'correct_picks' => 9]
            ]
        ]);

        $response = $this->api('GET', '/pickem-user-scores?page[limit]=10', 2);
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $payload = json_decode((string) $response->getBody(), true);
        $this->assertSame(2, $payload['meta']['total']);
        $this->assertSame(2, $payload['meta']['page']['total']);
        $this->assertSame(3, $payload['data'][0]['attributes']['userId']);
        $this->assertSame(1, $payload['data'][0]['attributes']['rank']);
        $this->assertSame(2, $payload['data'][1]['attributes']['userId']);
        $this->assertSame(2, $payload['data'][1]['attributes']['rank']);

        $filtered = $this->api('GET', '/pickem-user-scores?filter[user]=2', 2);
        $this->assertSame(200, $filtered->getStatusCode(), (string) $filtered->getBody());
        $filteredPayload = json_decode((string) $filtered->getBody(), true);
        $this->assertCount(1, $filteredPayload['data']);
        $this->assertSame(2, $filteredPayload['data'][0]['attributes']['rank']);
    }

    #[Test]
    public function filteredRankBreaksTiesWithoutExtraScoreQueries(): void
    {
        $this->prepareDatabase([
            UserScore::class => [
                ['user_id' => 1, 'season_id' => null, 'total_points' => 5, 'correct_picks' => 4],
                ['user_id' => 2, 'season_id' => null, 'total_points' => 5, 'correct_picks' => 4],
                ['user_id' => 3, 'season_id' => null, 'total_points' => 5, 'correct_picks' => 5],
                ['user_id' => 3, 'season_id' => 1, 'total_points' => 9, 'correct_picks' => 9]
            ]
        ]);

        $response = $this->api('GET', '/pickem-user-scores?filter[user]=2', 2);
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $payload = json_decode((string) $response->getBody(), true);
        $this->assertSame(2, $payload['data'][0]['attributes']['rank']);

        // Only the result page and its pagination count should query scores.
        $queries = array_filter($this->database()->getQueryLog(), fn ($entry) => str_contains($entry['query'], 'pickem_user_scores'));
        $this->assertCount(2, $queries);
        $this->assertSame(2, UserScore::where('user_id', 2)->firstOrFail()->calculateRank());
    }

    #[Test]
    public function picksIsolateUsersAndSupportUpdateAndDelete(): void
    {
        $pick2 = $this->api('POST', '/pickem-picks', 2, ['eventId' => 1, 'selectedOutcome' => 'home']);
        $this->assertSame(201, $pick2->getStatusCode(), (string) $pick2->getBody());
        $pick2Id = json_decode((string) $pick2->getBody(), true)['data']['id'];

        $this->assertSame(401, $this->api('PATCH', '/pickem-picks/'.$pick2Id, null, ['selectedOutcome' => 'away'])->getStatusCode());
        $this->assertSame(401, $this->api('DELETE', '/pickem-picks/'.$pick2Id, null)->getStatusCode());

        $pick3 = $this->api('POST', '/pickem-picks', 3, ['eventId' => 1, 'selectedOutcome' => 'away']);
        $this->assertSame(201, $pick3->getStatusCode(), (string) $pick3->getBody());

        // User 2 asking for user 3's picks still only receives user 2's picks.
        $isolated = $this->api('GET', '/pickem-picks?filter[user]=3', 2);
        $this->assertSame(200, $isolated->getStatusCode(), (string) $isolated->getBody());
        $isolatedData = json_decode((string) $isolated->getBody(), true)['data'];
        $this->assertCount(1, $isolatedData);
        $this->assertSame(2, $isolatedData[0]['attributes']['userId']);

        // Unfiltered list only returns actor's own picks.
        $unfiltered = $this->api('GET', '/pickem-picks', 2);
        $this->assertCount(1, json_decode((string) $unfiltered->getBody(), true)['data']);

        // Manager can view user 3's picks.
        $adminFiltered = $this->api('GET', '/pickem-picks?filter[user]=3', 1);
        $adminData = json_decode((string) $adminFiltered->getBody(), true)['data'];
        $this->assertCount(1, $adminData);
        $this->assertSame(3, $adminData[0]['attributes']['userId']);

        // User 2 can update and delete their own pick, but cannot delete user 3's pick.
        $pick3Id = json_decode((string) $pick3->getBody(), true)['data']['id'];
        $this->assertSame(403, $this->api('DELETE', "/pickem-picks/{$pick3Id}", 2)->getStatusCode());

        $updated = $this->api('PATCH', "/pickem-picks/{$pick2Id}", 2, ['selectedOutcome' => 'draw']);
        $this->assertSame(200, $updated->getStatusCode(), (string) $updated->getBody());
        $this->assertSame('draw', json_decode((string) $updated->getBody(), true)['data']['attributes']['selectedOutcome']);

        $this->assertSame(204, $this->api('DELETE', "/pickem-picks/{$pick2Id}", 2)->getStatusCode());
    }

    #[Test]
    public function recalculateToolAndDeletingMatchesRefreshScores(): void
    {
        $this->api('POST', '/pickem-picks', 2, ['eventId' => 1, 'selectedOutcome' => 'home']);
        $this->api('POST', '/pickem-events/1/result', 1, ['homeScore' => 2, 'awayScore' => 1]);
        $response = $this->api('POST', '/pickem/recalculate-all-scores');
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertSame(1, json_decode((string) $response->getBody(), true)['jobCount']);
        $this->assertSame(204, $this->api('DELETE', '/pickem-events/1')->getStatusCode());
        $this->assertSame(0, Pick::where('user_id', 2)->count());
        $this->assertEquals(0, UserScore::where('user_id', 2)->firstOrFail()->total_points);
    }
}
