<?php

namespace Tests\Feature;

use Aerni\Spotify\Clients\SpotifyClient;
use App\Models\{Admin, Artist, Gig, Show, Song, User};
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Tests\TestCase;

class RecommendationTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();
        config(['spotify.auth.client_id' => 'test-client', 'spotify.auth.client_secret' => 'test-secret']);
    }

    private function spotifyResponse($status, $payload)
    {
        $handler = new MockHandler([new Response($status, [], json_encode($payload))]);
        \SpotifyClient::swap(new SpotifyClient(['handler' => HandlerStack::create($handler)]));
        cache()->put('spotifyAccessToken', 'test-token');

        return $handler;
    }

    private function choices()
    {
        return Song::factory()->count(5)->sequence(function ($sequence) {
            return ['spotify_id' => 'track-'.$sequence->index];
        })->create();
    }

    public function test_spotify_failure_still_renders_a_catalog_song_and_its_sing_action()
    {
        $choices = $this->choices();
        $this->spotifyResponse(403, []);

        $this->get(route('recommendations.get', ['ids' => $choices->modelKeys()]))
            ->assertOk()->assertSee('Sim, vambora!')->assertSee('data-recommended="yes"', false);
    }

    public function test_only_available_spotify_ids_seed_the_recommendation()
    {
        $choices = $this->choices();
        $choices->first()->update(['spotify_id' => null]);
        $match = Song::factory()->create(['name' => 'Minha música recomendada', 'spotify_id' => 'match']);
        $handler = $this->spotifyResponse(200, ['tracks' => [['id' => 'match']]]);

        $this->get(route('recommendations.get', ['ids' => $choices->modelKeys()]))
            ->assertOk()->assertSee($match->name);

        parse_str($handler->getLastRequest()->getUri()->getQuery(), $query);
        $this->assertEqualsCanonicalizing(['track-1', 'track-2', 'track-3', 'track-4'], explode(',', $query['seed_tracks']));
    }

    public function test_a_selection_without_spotify_ids_works_offline()
    {
        $choices = Song::factory()->count(5)->create();
        \Spotify::shouldReceive('recommendations')->never();

        $this->get(route('recommendations.get', ['ids' => $choices->modelKeys()]))
            ->assertOk()->assertSee('Sim, vambora!');
    }

    public function test_unmatched_spotify_tracks_still_render_a_catalog_song()
    {
        $choices = $this->choices();
        $this->spotifyResponse(200, ['tracks' => [['id' => 'outside-catalog']]]);

        $this->get(route('recommendations.get', ['ids' => $choices->modelKeys()]))
            ->assertOk()->assertSee('Sim, vambora!');
    }

    public function test_an_unconfigured_provider_is_skipped_even_with_valid_seeds()
    {
        $choices = $this->choices();
        config(['spotify.auth.client_secret' => null]);
        \Spotify::shouldReceive('recommendations')->never();

        $this->get(route('recommendations.get', ['ids' => $choices->modelKeys()]))
            ->assertOk()->assertSee('Sim, vambora!');
    }

    public function test_choices_and_result_respect_the_selected_gigs_repertoire()
    {
        $choices = $this->choices();
        $unknown = Song::factory()->create(['name' => 'Fora do repertório', 'spotify_id' => 'unknown']);
        $hidden = Song::factory()->create(['name' => 'Artista oculto', 'spotify_id' => 'hidden',
            'artist_id' => Artist::factory()->hidden()]);
        $gig = Gig::factory()->live()->create();
        $musician = Admin::factory()->musician()->create(['unknown_songs' => [$unknown->id]]);
        $gig->musicians()->attach($musician->user_id);
        $guest = User::factory()->create();
        $guest->join($gig);
        $this->actingAs($guest)->withHeader('X-Live-Event', 'gig:'.$gig->id);

        $this->get(route('recommendations.choices'))->assertOk()
            ->assertSee($choices->first()->name)->assertDontSee($unknown->name)->assertDontSee($hidden->name);

        $this->spotifyResponse(200, ['tracks' => [['id' => 'unknown'], ['id' => 'hidden']]]);
        $this->get(route('recommendations.get', ['ids' => $choices->modelKeys()]))->assertOk()
            ->assertSee('Sim, vambora!')->assertDontSee($unknown->name)->assertDontSee($hidden->name);
    }

    public function test_a_show_without_karaoke_restrictions_can_load_choices()
    {
        $choices = Song::factory()->count(5)->create();
        $show = Show::factory()->create(['is_live' => true]);
        $user = Admin::factory()->create()->user;
        $user->shows()->attach($show);
        $this->actingAs($user)->withHeader('X-Live-Event', 'show:'.$show->id)
            ->get(route('recommendations.choices'))->assertOk()->assertSee($choices->first()->name);
    }

    public function test_a_small_or_removed_catalog_reports_the_challenge_as_unavailable()
    {
        $this->withExceptionHandling();
        Song::factory()->count(4)->create();
        $this->getJson(route('recommendations.choices'))->assertNotFound();

        Song::query()->delete();
        $this->getJson(route('recommendations.get', ['ids' => [1, 2, 3, 4, 5]]))->assertNotFound();
    }
}
