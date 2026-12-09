<?php

namespace Tests\Feature;

use App\Models\{Gig, Participant, Set, Show, SongRequest, User};
use Tests\AppTest;

class MultiEventTest extends AppTest
{
    /** @test */
    public function switching_from_the_event_page_leaves_the_first_event_and_one_exit_returns_to_the_picker()
    {
        $first = Gig::factory()->live()->create(['name' => 'Calindra', 'set_limit' => 3]);
        $second = Gig::factory()->live()->create(['name' => 'Boteco do Vidal']);
        Set::new($first);
        $select = route('gig.select');

        foreach ([$this->signIn(), $this->admin] as $user) {
            $this->actingAs($user);
            $this->from($select)->patch(route('gig.join', $first), ['guest_picker' => 1])
                ->assertRedirect(route('cardapio.index'));
            $this->get($select)->assertSee(route('gig.leave', $first));
            $entry = (new SongRequest)->add($user, $this->song, $first);
            $entry->invite($this->superAdmin);

            $this->from($select)->patch(route('gig.join', $second))->assertRedirect($select);
            $this->get($select)->assertSee(route('gig.leave', $second))->assertSee(route('gig.join', $first));
            $this->assertFalse($user->gig()->wherePivotNull('created_at')->whereKey($first->id)->exists());
            $this->assertDatabaseMissing('song_requests', ['id' => $entry->id]);
            $this->assertDatabaseMissing('invitations', ['song_request_id' => $entry->id]);
            $this->assertEquals(0, $first->sets()->first()->queue);
            $this->assertEquals(3, $first->sets()->first()->songs_left);

            $this->from($select)->patch(route('gig.leave', $second))->assertRedirect($select);
            foreach ([$select, route('cardapio.index'), route('home')] as $page)
                $this->get($page)->assertOk()->assertSee('id="guest-live-gigs-modal"', false)->assertDontSee('id="gig-banner"', false);
            $this->assertFalse($user->gig()->wherePivotNull('created_at')->exists());
        }
    }

    /** @test */
    public function a_failed_switch_keeps_the_current_event_and_its_queue()
    {
        $this->withExceptionHandling();
        $user = $this->signIn($this->admin);
        $first = Gig::factory()->live()->create(['set_limit' => 3]);
        $second = Gig::factory()->live()->create(['password' => '0427']);
        $this->patch(route('gig.join', $first), ['guest_picker' => 1])->assertRedirect(route('cardapio.index'));
        Set::new($first);
        $entry = (new SongRequest)->add($user, $this->song, $first);

        $this->patch(route('gig.join', $second), ['guest_picker' => 1, 'password' => '1234'])
            ->assertRedirect(route('gig.entry', $second))->assertSessionHas('error')
            ->assertSessionHas('live_event.key', 'gig:'.$first->id);
        $this->assertDatabaseHas('song_requests', ['id' => $entry->id]);
        $this->assertEquals(1, $first->sets()->first()->queue);
        $this->assertEquals([$first->id], $user->gig()->wherePivotNull('created_at')->pluck('gigs.id')->all());
    }

    /** @test */
    public function an_explicit_exit_stays_outside_on_refresh_and_venue_landings_until_the_next_choice()
    {
        $user = $this->signIn($this->admin);
        $elsewhere = Gig::factory()->live()->create();
        $first = Gig::factory()->live()->create();
        $second = Gig::factory()->live()->create();
        $user->join($elsewhere);
        session()->forget('live_event');
        $this->get(route('home'))->assertOk()->assertSee('id="guest-live-gigs-modal"', false);
        $this->patch(route('gig.join', $first), ['guest_picker' => 1])->assertRedirect(route('cardapio.index'));
        $this->patch(route('gig.join', $second))->assertRedirect();
        $this->patch(route('gig.leave', $second))->assertRedirect();
        $this->get(route('gig.select'))->assertOk()->assertSee('id="guest-live-gigs-modal"', false);
        $this->assertEquals([$elsewhere->id], $user->gig()->wherePivotNull('created_at')->pluck('gigs.id')->all());

        $outside = session('live_event');
        // Even a stale session snapshot cannot override this browser's explicit exit.
        $this->withSession(['live_event' => ['user_id' => $user->id, 'key' => 'gig:'.$elsewhere->id]])
            ->withCookie('live_event', json_encode($outside));
        $elsewhere->update(['is_live' => false, 'scheduled_for' => now()->subDays(2)]);
        $first->update(['is_live' => false, 'scheduled_for' => now()->subDays(2)]);
        foreach (['http://'.$second->venue->uid.'.quaseidolos.test/', route('cardapio.index'), route('cardapio.search')] as $page)
            $this->get($page)->assertOk()->assertDontSee('id="gig-banner"', false);
        $this->assertFalse($user->gig()->whereKey($second->id)->exists());
        $this->get(route('setlists.admin'))->assertRedirect(route('gig.select', ['origin' => route('setlists.admin')]));
        $this->patch(route('gig.join', $second), ['guest_picker' => 1])->assertRedirect(route('cardapio.index'))
            ->assertSessionHas('live_event.key', 'gig:'.$second->id);
        $this->assertTrue($user->gig()->whereKey($second->id)->exists());
    }

    /** @test */
    public function an_old_guest_form_never_sends_its_song_to_a_different_event()
    {
        $user = $this->signIn();
        $first = Gig::factory()->live()->create();
        $second = Gig::factory()->live()->create();
        $user->join($first);
        $user->join($second);

        $this->withExceptionHandling()->postJson(route('song-requests.store', $this->song), [
            '_live_event' => 'gig:'.$first->id,
        ])->assertStatus(409);

        $this->assertDatabaseCount('song_requests', 0);
    }

    /** @test */
    public function an_admin_can_refresh_and_submit_in_each_of_two_open_event_pages()
    {
        $user = $this->signIn($this->admin);
        $first = Gig::factory()->live()->create();
        $second = Gig::factory()->live()->create();
        $user->join($first);
        $this->joinOnAnotherDevice($user, $second);

        foreach ([$first, $second, $first] as $index => $gig) {
            $this->post(route('song-requests.store', $this->song), [
                '_live_event' => 'gig:'.$gig->id,
                'user_name' => 'Singer '.$index,
            ])->assertRedirect();
            $this->assertDatabaseHas('song_requests', ['user_name' => 'Singer '.$index, 'gig_id' => $gig->id]);
        }

        $this->getJson(route('setlists.table'), ['X-Live-Event' => 'gig:'.$first->id])
            ->assertOk()->assertSee('Singer 0')->assertSee('Singer 2')->assertDontSee('Singer 1');
        $this->getJson(route('setlists.table'), ['X-Live-Event' => 'gig:'.$second->id])
            ->assertOk()->assertSee('Singer 1')->assertDontSee('Singer 0');
        $this->assertDatabaseCount('gigs', 2);
    }

    /** @test */
    public function rejoining_the_same_event_does_not_delete_requests_or_invitations()
    {
        $user = $this->signIn();
        $gig = Gig::factory()->live()->create(['set_limit' => 2]);
        $user->join($gig);
        Set::new($gig);
        $entry = (new SongRequest)->add($user, $this->song, $gig);
        $entry->invite($this->admin);
        $user->join($gig);

        $this->assertDatabaseHas('song_requests', ['id' => $entry->id]);
        $this->assertDatabaseHas('invitations', ['song_request_id' => $entry->id]);
        $this->assertEquals(1, $gig->sets()->first()->queue);
        $this->assertEquals(1, $gig->participants()->count());
    }

    /** @test */
    public function guest_switching_returns_slots_in_the_previous_event_and_preserves_history()
    {
        $user = $this->signIn();
        $first = Gig::factory()->live()->create(['set_limit' => 3]);
        $second = Gig::factory()->live()->create();
        $user->join($first);
        Set::new($first);
        $entry = (new SongRequest)->add($user, $this->song, $first);
        $entry->invite($this->admin);
        $history = SongRequest::factory()->finished()->create(['user_id' => $user, 'gig_id' => $first]);
        $user->join($second);

        $this->assertDatabaseMissing('song_requests', ['id' => $entry->id]);
        $this->assertDatabaseMissing('invitations', ['song_request_id' => $entry->id]);
        $this->assertDatabaseHas('song_requests', ['id' => $history->id]);
        $this->assertEquals(0, $first->sets()->first()->queue);
        $this->assertEquals(3, $first->sets()->first()->songs_left);
    }

    /** @test */
    public function confirmed_history_in_a_reopened_event_does_not_override_the_current_membership()
    {
        $user = $this->signIn();
        $old = Gig::factory()->live()->create();
        $current = Gig::factory()->live()->create();
        Participant::create(['gig_id' => $old->id, 'user_id' => $user->id, 'created_at' => now()->subDay()]);
        $user->join($current);
        $user->checkLiveGig();
        $this->assertTrue($user->liveGig->is($current));
    }

    /** @test */
    public function a_request_bound_to_a_closed_event_does_not_auto_join_another_event()
    {
        $user = $this->signIn();
        $first = Gig::factory()->live()->create();
        $second = Gig::factory()->live()->create();
        $user->join($first);
        $first->update(['is_live' => false]);

        $this->withExceptionHandling()->getJson(route('cardapio.modal', $this->song), [
            'X-Live-Event' => 'gig:'.$first->id,
        ])->assertStatus(409);
        $this->assertFalse($user->gig()->whereKey($second->id)->exists());
    }

    /** @test */
    public function two_admin_browser_sessions_keep_their_own_selected_event()
    {
        $user = $this->signIn($this->admin);
        $first = Gig::factory()->live()->create();
        $second = Gig::factory()->live()->create();
        $user->join($first);
        $this->joinOnAnotherDevice($user, $second);
        foreach ([$first, $second, $first] as $event) {
            $this->withSession(['live_event' => ['user_id' => $user->id, 'key' => 'gig:'.$event->id]])
                ->get(route('setlists.admin'))->assertOk()
                ->assertViewHas('gig', function ($gig) use ($event) { return $gig->is($event); });
        }
    }

    /** @test */
    public function a_background_request_from_another_venue_never_switches_membership()
    {
        $user = $this->signIn();
        $first = Gig::factory()->live()->create();
        $second = Gig::factory()->live()->create();
        $user->join($first);
        $entry = (new SongRequest)->add($user, $this->song, $first);

        $this->getJson('http://'.$second->venue->uid.'.quaseidolos.test/cardapio/'.$this->song->id.'/modal',
            ['X-Live-Event' => 'gig:'.$first->id])->assertOk();

        $this->assertDatabaseHas('song_requests', ['id' => $entry->id, 'gig_id' => $first->id]);
        $this->assertFalse($user->gig()->whereKey($second->id)->exists());
    }

    /** @test */
    public function event_context_cannot_bypass_membership_or_a_password()
    {
        $user = $this->signIn();
        $first = Gig::factory()->live()->create();
        $private = Gig::factory()->live()->withPassword()->create();
        $user->join($first);
        $this->withExceptionHandling()->postJson(route('song-requests.store', $this->song), [
            '_live_event' => 'gig:'.$private->id,
        ])->assertStatus(409);
        $this->assertFalse($user->gig()->whereKey($private->id)->exists());
        $this->assertDatabaseCount('song_requests', 0);
    }

    /** @test */
    public function leaving_one_admin_event_preserves_the_other_queue_and_its_counters()
    {
        $user = $this->signIn($this->admin);
        $first = Gig::factory()->live()->create(['set_limit' => 3]);
        $second = Gig::factory()->live()->create(['set_limit' => 4]);
        $user->join($first);
        Set::new($first);
        $firstEntry = (new SongRequest)->add($user, $this->song, $first);
        $this->joinOnAnotherDevice($user, $second);
        Set::new($second);
        $secondEntry = (new SongRequest)->add($user, $this->song, $second);
        $user->leave($first);

        $this->assertDatabaseMissing('song_requests', ['id' => $firstEntry->id]);
        $this->assertDatabaseHas('song_requests', ['id' => $secondEntry->id]);
        $this->assertEquals(0, $first->sets()->first()->queue);
        $this->assertEquals(1, $second->sets()->first()->queue);
        $this->assertEquals(3, $second->sets()->first()->songs_left);
    }

    /** @test */
    public function automatic_reads_do_not_create_or_modify_event_records()
    {
        $user = $this->signIn($this->admin);
        $first = Gig::factory()->live()->create(['name' => 'Event A']);
        $second = Gig::factory()->live()->sandbox()->create(['name' => 'Existing test event']);
        $user->join($first);
        $before = Gig::orderBy('id')->get()->toArray();
        foreach (['home', 'cardapio.index', 'setlists.admin', 'setlists.table'] as $route) {
            $this->get(route($route), ['X-Live-Event' => 'gig:'.$first->id])->assertOk();
        }
        $this->assertEquals($before, Gig::orderBy('id')->get()->toArray());
        $this->assertTrue($user->liveGig->is($first));
    }

    /** @test */
    public function an_assigned_live_show_does_not_override_an_explicit_karaoke_selection()
    {
        $user = $this->signIn($this->admin);
        $show = Show::factory()->create(['is_live' => true]);
        $user->shows()->attach($show);
        $gig = Gig::factory()->live()->create();
        $user->join($gig);
        $this->get(route('setlists.admin'))->assertOk()
            ->assertViewHas('gig', function ($selected) use ($gig) { return $selected->is($gig); });
    }

    /** @test */
    public function stale_native_forms_use_the_existing_error_feedback_without_writing_a_song()
    {
        $user = $this->signIn();
        $first = Gig::factory()->live()->create();
        $second = Gig::factory()->live()->create();
        $user->join($first);
        $user->join($second);
        $this->withExceptionHandling()->from(route('cardapio.index'))
            ->post(route('song-requests.store', $this->song), ['_live_event' => 'gig:'.$first->id])
            ->assertRedirect(route('cardapio.index'))->assertSessionHas('setlist-error');
        $this->assertDatabaseCount('song_requests', 0);
    }

    /** @test */
    public function native_submissions_restore_their_event_for_the_redirect_but_background_refreshes_do_not()
    {
        $user = $this->signIn($this->admin);
        $first = Gig::factory()->live()->create();
        $second = Gig::factory()->live()->create();
        $user->join($first);
        $this->joinOnAnotherDevice($user, $second);

        $this->getJson(route('setlists.table'), ['X-Live-Event' => 'gig:'.$first->id])
            ->assertOk()->assertSessionHas('live_event.key', 'gig:'.$second->id);
        $this->post(route('song-requests.store', $this->song), ['_live_event' => 'gig:'.$first->id])
            ->assertRedirect()->assertSessionHas('live_event.key', 'gig:'.$first->id);
    }

    /** @test */
    public function an_older_session_snapshot_cannot_override_the_browsers_latest_selection()
    {
        $user = $this->signIn($this->admin);
        $first = Gig::factory()->live()->create();
        $second = Gig::factory()->live()->create();
        $user->join($first);
        $this->joinOnAnotherDevice($user, $second);
        $this->withSession(['live_event' => ['user_id' => $user->id, 'key' => 'gig:'.$first->id]])
            ->withCookie('live_event', json_encode(['user_id' => $user->id, 'key' => 'gig:'.$second->id]))
            ->get(route('setlists.admin'))->assertOk()
            ->assertViewHas('gig', function ($gig) use ($second) { return $gig->is($second); });
    }

    /** @test */
    public function background_responses_do_not_overwrite_the_browser_selection_cookie()
    {
        $user = $this->signIn($this->admin);
        $first = Gig::factory()->live()->create();
        $second = Gig::factory()->live()->create();
        $user->join($first);
        $this->joinOnAnotherDevice($user, $second);
        cookie()->unqueue('live_event');
        $this->withCookie('live_event', json_encode(['user_id' => $user->id, 'key' => 'gig:'.$second->id]))
            ->get(route('setlists.table'), ['X-Requested-With' => 'XMLHttpRequest', 'X-Live-Event' => 'gig:'.$first->id])
            ->assertOk()->assertCookieMissing('live_event');
    }

    private function joinOnAnotherDevice(User $user, Gig $gig)
    {
        // A second browser has its own session and has never selected the first event.
        session()->forget('live_event');
        $user->join($gig);
    }
}
