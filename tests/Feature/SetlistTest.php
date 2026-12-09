<?php

namespace Tests\Feature;

use Tests\AppTest;
use App\Models\{Gig, SongRequest, Song};
use App\Events\SetlistReordered;

class SetlistTest extends AppTest
{
    public function setUp() : void
    {
        parent::setUp();

        $this->gig = Gig::factory()->live()->create();
    }

    /** @test */
    public function admins_can_see_songs_in_the_setlist()
    {
        $this->signIn($this->admin);

        auth()->user()->join($this->gig);

        (new SongRequest)->add(auth()->user(), $this->song, auth()->user()->gig()->live()->first());

        $this->get(route('setlists.admin'))->assertSee($this->song->name);
    }

    /** @test */
    public function super_admins_can_pause_and_resume_the_event_from_setlist_options()
    {
        $this->signIn($this->superAdmin)->join($this->gig);
        $setlist = route('setlists.admin');
        $action = route('gig.pause', $this->gig);

        foreach (['Pausar evento' => true, 'Retomar evento' => false] as $label => $pausedAfterSubmit) {
            $page = $this->get($setlist)->assertOk();
            $document = new \DOMDocument;
            $document->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);

            // The edit modal is nested in Opções until the browser moves both to the page body.
            $forms = $xpath->query('//form[@action="'.$action.'"][ancestor::*[@id][1]/@id="screens-modal"]');
            $this->assertCount(1, $forms);
            $form = $forms->item(0);
            $this->assertSame('POST', strtoupper($form->getAttribute('method')));
            $this->assertSame($label, $xpath->evaluate('string(.//button/@aria-label)', $form));
            $this->assertSame($pausedAfterSubmit ? 'Ao vivo!' : 'Pausado', $xpath->evaluate('normalize-space(../h6)', $form));
            $token = $xpath->evaluate('string(.//input[@name="_token"]/@value)', $form);
            $this->assertSame(csrf_token(), $token);

            $this->from($setlist)->post($form->getAttribute('action'), ['_token' => $token])
                ->assertRedirect($setlist);
            $this->assertSame($pausedAfterSubmit, $this->gig->fresh()->isPaused());
        }
    }

    /** @test */
    public function only_admins_can_see_songs_in_the_setlist()
    {
        $this->expectException('Illuminate\Auth\Access\AuthorizationException');

        $this->signIn();

        auth()->user()->join($this->gig);

        (new SongRequest)->add(auth()->user(), $this->song, auth()->user()->gig()->live()->first());

        $this->get(route('setlists.admin'));
    }

    /** @test */
    public function admins_can_reorder_a_setlist()
    {
        $this->signIn();
        
        auth()->user()->join($this->gig);
        
        $gig = auth()->user()->gig()->live()->first();

        (new SongRequest)->add(auth()->user(), Song::factory()->create(), $gig);
        (new SongRequest)->add(auth()->user(), Song::factory()->create(), $gig);
        (new SongRequest)->add(auth()->user(), Song::factory()->create(), $gig);

        $oldSetlist = $gig->setlist;

        $this->logout();

        $this->signIn($this->admin);

        $newOrder = [
            json_encode(['id' => 1, 'order' => 2]),
            json_encode(['id' => 2, 'order' => 3]),
            json_encode(['id' => 3, 'order' => 1]),
        ];

        $this->get(route('setlists.table', ['newOrder' => $newOrder]));

        $this->assertNotEquals($oldSetlist, $gig->fresh()->setlist);
    }

    /** @test */
    public function when_a_setlist_is_reordered_an_event_is_fired()
    {
        $this->signIn();
        
        auth()->user()->join($this->gig);
        
        $gig = auth()->user()->gig()->live()->first();

        (new SongRequest)->add(auth()->user(), Song::factory()->create(), $gig);
        (new SongRequest)->add(auth()->user(), Song::factory()->create(), $gig);
        (new SongRequest)->add(auth()->user(), Song::factory()->create(), $gig);

        $oldSetlist = $gig->setlist;

        $this->logout();

        $this->signIn($this->admin);

        $newOrder = [
            json_encode(['id' => 1, 'order' => 2]),
            json_encode(['id' => 2, 'order' => 3]),
            json_encode(['id' => 3, 'order' => 1]),
        ];

        $this->get(route('setlists.table', ['newOrder' => $newOrder]));

        \Event::assertDispatched(SetlistReordered::class);
    }

    /** @test */
    public function admin_requests_can_exceed_the_user_limit_set_by_the_gig()
    {
        $this->expectNotToPerformAssertions();

        $this->signIn($this->admin);

        $gig = Gig::factory()->create(['is_live' => true, 'songs_limit_per_user' => 1]);
        
        auth()->user()->join($gig);
        
        $this->post(route('song-requests.store', Song::factory()->create()));

        $this->post(route('song-requests.store', Song::factory()->create()));

        $this->post(route('song-requests.store', Song::factory()->create()));
    }

    /** @test */
    public function admin_requests_can_exceed_the_total_limit_set_by_the_gig()
    {
        $this->expectNotToPerformAssertions();

        $this->signIn($this->admin);

        $gig = Gig::factory()->create(['is_live' => true, 'songs_limit' => 1]);
        
        auth()->user()->join($gig);

        $this->post(route('song-requests.store', Song::factory()->create()));

        $this->post(route('song-requests.store', Song::factory()->create()));
        
        $this->post(route('song-requests.store', Song::factory()->create()));
    }

    /** @test */
    public function admin_requests_are_included_in_the_setlist_count()
    {
        $this->signIn($this->admin);

        $gig = Gig::factory()->create(['is_live' => true, 'songs_limit' => 1]);
        
        auth()->user()->join($gig);

        $this->assertEquals($gig->setlist()->count(), 0);

        $this->post(route('song-requests.store', Song::factory()->create()));

        $this->assertEquals($gig->setlist()->count(), 1);
    }

    /** @test */
    public function when_a_request_is_completed_the_order_of_the_rest_of_the_list_is_updated()
    {
        $this->signIn();

        auth()->user()->join($this->gig);

        $this->post(route('song-requests.store', Song::factory()->create()));

        $this->post(route('song-requests.store', Song::factory()->create()));
        
        $this->post(route('song-requests.store', Song::factory()->create()));

        $firstRequest = SongRequest::find(1);
        $secondRequest = SongRequest::find(2);

        $this->signIn($this->admin);

        $this->assertEquals(1, $secondRequest->order);

        $this->post(route('song-requests.finish', $firstRequest));

        $this->assertEquals(0, $secondRequest->fresh()->order);
    }

    /** @test */
    public function when_a_request_is_cancelled_the_order_of_the_rest_of_the_list_is_updated()
    {
        $this->signIn();

        auth()->user()->join($this->gig);

        $this->post(route('song-requests.store', Song::factory()->create()));

        $this->post(route('song-requests.store', Song::factory()->create()));
        
        $this->post(route('song-requests.store', Song::factory()->create()));

        $firstRequest = SongRequest::find(1);
        $secondRequest = SongRequest::find(2);

        $this->signIn($this->admin);

        $this->assertEquals(1, $secondRequest->order);

        $this->delete(route('song-requests.cancel', $firstRequest));

        $this->assertEquals(0, $secondRequest->fresh()->order);
    }

    /** @test */
    public function the_site_does_not_crash_if_a_user_delete_their_account_before_the_song_request_is_confirmed()
    {
        $this->expectNotToPerformAssertions();

        $this->signIn();

        auth()->user()->join($this->gig);

        $this->post(route('song-requests.store', Song::factory()->create()));

        $firstRequest = SongRequest::find(1);

        $this->delete(route('profile.destroy'));

        $this->signIn($this->admin);

        $this->post(route('song-requests.finish', $firstRequest));
    }
}
