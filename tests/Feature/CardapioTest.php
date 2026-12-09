<?php

namespace Tests\Feature;

use Tests\AppTest;
use App\Models\{Song, Artist, Genre, Admin, Gig, SongRequest};

class CardapioTest extends AppTest
{
    /** @test */
    public function the_search_form_can_submit_a_short_query_without_javascript()
    {
        $song = Song::factory()->create(['name' => 'Faixa de teste']);
        $html = $this->get(route('cardapio.index'))->assertOk()->getContent();
        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $form = $xpath->query('//*[@id="cardapio-search"]//form[@role="search"]')->item(0);
        $this->assertNotNull($form);
        $this->assertSame('get', $form->getAttribute('method'));
        $this->assertFalse($form->hasAttribute('onsubmit'));
        $field = $xpath->query('.//input[@type="search" and @enterkeyhint="search"]', $form)->item(0);
        $this->assertNotNull($field);

        $query = http_build_query([$field->getAttribute('name') => 'fa']);
        $this->get($form->getAttribute('action').'?'.$query)->assertOk()
            ->assertSeeInOrder(['id="results"', $song->name, 'id="cardapio-browse" hidden'], false);
    }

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
    public function another_musicians_exclusions_cannot_hide_bon_jovi_from_my_catalog()
    {
        $artist = Artist::factory()->create(['name' => 'Bon Jovi']);
        $rock = Genre::factory()->create(['name' => 'Rock']);
        $titles = ['Always', 'Bad Medicine', 'Bed of Roses', 'Have a Nice Day',
            "It's My Life", "Livin' on a Prayer", 'Runaway'];
        $ids = [];
        foreach ($titles as $title) {
            $ids[] = Song::factory()->create(['name' => $title, 'artist_id' => $artist, 'genre_id' => $rock])->id;
        }

        $otherArtist = Artist::factory()->create(['name' => 'Other artist']);
        $this->song->update(['name' => 'Freak', 'artist_id' => $otherArtist->id, 'genre_id' => $rock->id]);
        $excluded = [$this->song->id];
        foreach (['Toxic', 'Sultans of Swing', 'Highway to Hell'] as $title) {
            $excluded[] = Song::factory()->create(['name' => $title, 'artist_id' => $otherArtist, 'genre_id' => $rock])->id;
        }
        $this->admin->admin->update(['unknown_songs' => $excluded]);
        $bandmate = Admin::factory()->musician()->create(['unknown_songs' => array_slice($ids, 0, 6)]);
        $gig = Gig::factory()->live()->create();
        $gig->musicians()->attach([$this->admin->id, $bandmate->user_id]);
        $this->signIn($this->admin)->join($gig);

        $search = route('cardapio.search', ['input' => 'bon', 'paginate' => true]);
        $this->get($search, ['X-Live-Event' => 'gig:'.$gig->id])
            ->assertOk()->assertSee('7 músicas')->assertSeeInOrder($titles);
        $this->get(route('cardapio.index', ['artista' => $artist->slug]))->assertOk()->assertSeeInOrder($titles);

        $entry = SongRequest::factory()->create(['user_id' => $this->admin, 'gig_id' => $gig, 'song_id' => $ids[6]]);
        $this->get(route('cardapio.search', ['input' => 'bon', 'song_request_id' => $entry->id,
            'table' => 'pages.song-requests.change.table']))->assertOk()->assertSee('1 música')->assertSee('Runaway');

        $this->signIn()->join($gig);
        $this->get($search)->assertOk()->assertSee('1 música')->assertSee('Runaway')->assertDontSee('Always');
    }

    /** @test */
    public function my_exclusions_hide_only_the_selected_song_ids_even_without_an_event()
    {
        $artist = Artist::factory()->create(['name' => 'Bon Jovi']);
        $excluded = Song::factory()->create(['name' => 'Always', 'artist_id' => $artist]);
        $sibling = Song::factory()->create(['name' => 'Runaway', 'artist_id' => $artist, 'genre_id' => $excluded->genre_id]);
        $other = Song::factory()->create(['name' => 'Always', 'genre_id' => $excluded->genre_id]);
        $this->admin->admin->update(['unknown_songs' => [$excluded->id]]);
        $this->signIn($this->admin);

        $this->get(route('cardapio.search', ['input' => 'bon']))->assertOk()
            ->assertDontSee($excluded->name)->assertSee($sibling->name);
        $this->get(route('cardapio.index', ['input' => 'Always']))->assertOk()
            ->assertViewHas('songs', fn ($songs) => $songs->pluck('id')->all() === [$other->id]);
        $this->get(route('cardapio.index'))->assertOk()
            ->assertViewHas('artists', fn ($artists) => $artists->contains($artist));
    }

    /** @test */
    public function a_guest_can_search_by_genre()
    {
        $genre = Genre::factory()->create(['name' => 'foo']);
        $song = Song::factory()->create(['genre_id' => $genre]);

        $this->get(route('cardapio.search', ['input' => 'foo']))->assertSee($song->name);
    }
}
