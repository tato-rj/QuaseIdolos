<?php

namespace Tests\Feature;

use Tests\AppTest;
use App\Models\{Song, Artist, Genre};

class CardapioTest extends AppTest
{
    /** @test */
    public function opening_a_text_search_places_matches_before_the_hidden_browse_options()
    {
        $song = Song::factory()->create(['name' => 'Search layout fixture']);

        $this->get(route('cardapio.index', ['input' => $song->name]))->assertOk()
            ->assertSeeInOrder(['id="cardapio-search"', 'aria-label="'.__('views/cardapio.reset-btn').'"',
                'id="results"', $song->name, 'id="cardapio-browse" hidden'], false)
            ->assertDontSee('id="clear-results"', false);

        $this->get(route('cardapio.index', ['musica' => $song->id]))->assertOk()
            ->assertSee('id="clear-results"', false)->assertSee('id="cardapio-browse" hidden', false);
    }

    /** @test */
    public function empty_and_unmatched_searches_leave_the_browse_options_available()
    {
        $this->get(route('cardapio.index', ['input' => '']))->assertOk()
            ->assertDontSee('id="cardapio-browse" hidden', false)
            ->assertDontSee('id="clear-results"', false)
            ->assertDontSee('role="status">'.__('views/table.total'), false);

        $this->get(route('cardapio.index', ['input' => 'missing-song-1234']))->assertOk()
            ->assertSee(__('views/table.total').' 0 músicas')
            ->assertDontSee('id="cardapio-browse" hidden', false);
    }

    /** @test */
    public function a_guest_can_search_by_song()
    {
        $song = Song::factory()->create(['name' => 'Some song']);

        $this->get(route('cardapio.search', ['input' => 'some']))->assertSee($song->name);
    }

    /** @test */
    public function a_guest_can_search_by_artist()
    {
        $song = Song::factory()->create(['artist_id' => Artist::factory()->create(['name' => 'Cassia Eller'])]);

        $this->get(route('cardapio.search', ['input' => 'cassia']))->assertSee($song->name);
    }

    /** @test */
    public function a_guest_can_search_by_genre()
    {
        $genre = Genre::factory()->create(['name' => 'foo']);
        $song = Song::factory()->create(['genre_id' => $genre]);

        $this->get(route('cardapio.search', ['input' => 'foo']))->assertSee($song->name);
    }
}
