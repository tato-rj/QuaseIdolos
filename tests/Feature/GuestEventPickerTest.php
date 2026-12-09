<?php

namespace Tests\Feature;

use App\Models\{Gig, SocialAccount, User};
use Laravel\Socialite\Facades\Socialite;
use Tests\AppTest;

class GuestEventPickerTest extends AppTest
{
    private const MODAL = 'id="guest-live-gigs-modal"';

    /** @test */
    public function visitors_see_the_current_public_live_choices_on_every_landing()
    {
        Gig::factory()->create();
        Gig::factory()->live()->sandbox()->create();
        Gig::factory()->live()->create(['is_private' => true]);
        $this->get(route('home'))->assertOk()->assertDontSee(self::MODAL, false);

        $first = Gig::factory()->live()->create(['name' => 'Karaokê da Praça']);
        $this->get(route('home'))->assertOk()->assertDontSee(self::MODAL, false);

        $second = Gig::factory()->live()->create(['password' => '0793']);
        $this->get(route('cardapio.index'))->assertOk()->assertSee(self::MODAL, false)
            ->assertSee('Hoje é um dia especial!')->assertSee('Temos 2 eventos simultâneos.')
            ->assertSee($first->name)->assertSee($second->venue->name)
            ->assertSee(route('gig.entry', $first))->assertSee(route('gig.entry', $second))
            ->assertDontSee('value="0793"', false);

        // Existing sessions may already contain the old once-per-session marker.
        $this->withSession(['offered_live_gigs' => [$first->id, $second->id]]);
        foreach (['home', 'home', 'cardapio.index', 'privacy', 'terms', 'login', 'register', 'password.request'] as $route) {
            $this->get(route($route))->assertOk()->assertSee(self::MODAL, false)->assertSee('Temos 2 eventos simultâneos.');
        }
        $third = Gig::factory()->live()->paused()->create();
        $this->get(route('home'))->assertOk()->assertSee(self::MODAL, false)
            ->assertSee('Temos 3 eventos simultâneos.')->assertSee('Pausado');

        $second->update(['is_live' => false]);
        $third->update(['is_live' => false]);
        $this->get(route('privacy'))->assertOk()->assertDontSee(self::MODAL, false);
        $this->assertDatabaseCount('participants', 0);
    }

    /** @test */
    public function signing_in_returns_to_the_chosen_event_and_requires_its_password()
    {
        $this->withExceptionHandling();
        $first = Gig::factory()->live()->create();
        $chosen = Gig::factory()->live()->create(['name' => 'Evento escolhido', 'password' => '0427']);
        $user = User::factory()->create(['password' => bcrypt('guest-password')]);
        $entry = route('gig.entry', $chosen);

        $this->get(route('home'))->assertSee($entry);
        $this->get($entry)->assertRedirect(route('login'))->assertSessionHas('url.intended', $entry);
        $this->get(route('login'))->assertOk()->assertSee(self::MODAL, false)
            ->assertDontSee('href="'.$entry.'"', false)->assertSee(route('gig.entry', $first));
        $this->post(route('login'), ['email' => $user->email, 'password' => 'guest-password'])->assertRedirect($entry);
        $this->get($entry)->assertOk()->assertSee($chosen->name)->assertSee('Senha do evento')
            ->assertSee(self::MODAL, false)->assertSee(route('gig.join', $chosen))
            ->assertDontSee('href="'.$entry.'"', false);
        $this->patch(route('gig.join', $chosen), ['guest_picker' => 1, 'password' => '1234'])
            ->assertRedirect($entry)->assertSessionHas('error');
        $this->assertDatabaseCount('participants', 0);

        $this->patch(route('gig.join', $chosen), ['guest_picker' => 1, 'password' => '0427'])
            ->assertRedirect(route('cardapio.index'))->assertSessionHas('live_event.key', 'gig:'.$chosen->id);
        $this->get(route('cardapio.index'))->assertOk()->assertSee('gig-welcome-modal')->assertDontSee(self::MODAL, false);
        $this->assertDatabaseCount('participants', 1);
    }

    /** @test */
    public function a_social_login_also_returns_to_the_chosen_event()
    {
        $this->withExceptionHandling();
        $chosen = Gig::factory()->live()->create();
        Gig::factory()->live()->create();
        $account = SocialAccount::factory()->create();
        $providerUser = (new \Laravel\Socialite\Two\User)->map([
            'id' => $account->social_id, 'avatar' => 'https://example.test/avatar.jpg',
        ]);
        Socialite::shouldReceive('driver->stateless->user')->once()->andReturn($providerUser);

        $this->get(route('gig.entry', $chosen))->assertRedirect(route('login'));
        $this->get(route('socialite-callback', $account->social_provider))->assertRedirect(route('gig.entry', $chosen));
        $this->assertAuthenticatedAs($account->user);
        $this->assertDatabaseCount('participants', 0);
    }

    /** @test */
    public function an_unjoined_guest_can_enter_directly_from_the_cardapio_picker()
    {
        $user = $this->signIn();
        $first = Gig::factory()->live()->create();
        $chosen = Gig::factory()->live()->create();
        $this->get(route('cardapio.index'))->assertOk()->assertSee(self::MODAL, false)
            ->assertSee(route('gig.join', $chosen));
        $this->assertDatabaseCount('participants', 0);

        $this->patch(route('gig.join', $chosen), ['guest_picker' => 1])->assertRedirect(route('cardapio.index'));
        $this->assertTrue($user->joined($chosen));
        $this->assertFalse($user->joined($first));
        $this->get(route('home'))->assertDontSee(self::MODAL, false);
        $this->patch(route('gig.leave', $chosen))->assertRedirect();
        foreach (['favorites.index', 'setlists.user', 'profile.show'] as $route) {
            $this->get(route($route))->assertOk()->assertSee(self::MODAL, false);
        }
    }

    /** @test */
    public function a_stale_choice_cannot_auto_join_the_only_remaining_event()
    {
        $this->signIn();
        $chosen = Gig::factory()->live()->create(['scheduled_for' => now()->subDays(2)]);
        Gig::factory()->live()->create();
        $this->get(route('home'))->assertSee(self::MODAL, false);
        $chosen->update(['is_live' => false]);
        $entry = route('gig.entry', $chosen);
        $this->patch(route('gig.join', $chosen), ['guest_picker' => 1])->assertRedirect($entry);
        $this->get($entry)->assertOk()->assertSee('Esse evento não está aberto');
        $this->assertDatabaseCount('participants', 0);
    }

    /** @test */
    public function venue_landings_offer_all_choices_until_the_user_joins()
    {
        $first = Gig::factory()->live()->create();
        $second = Gig::factory()->live()->create();
        $home = route('home');
        $venue = 'http://'.$first->venue->uid.'.quaseidolos.test/';
        $this->get($venue)->assertOk()->assertSee(self::MODAL, false)->assertSee(route('gig.entry', $second));
        $this->get($home, ['X-Requested-With' => 'XMLHttpRequest'])->assertDontSee(self::MODAL, false);
        $this->signIn();
        $this->get($venue)->assertOk()->assertSee(self::MODAL, false)->assertSee(route('gig.join', $second));
        $this->assertDatabaseCount('participants', 0);
    }

    /** @test */
    public function an_unjoined_admin_gets_the_picker_and_existing_feedback_is_preserved()
    {
        $first = Gig::factory()->live()->create();
        Gig::factory()->live()->create();
        $this->signIn($this->admin);
        $this->withSession(['setlist-error' => 'Feedback'])->get(route('artists.index'))
            ->assertOk()->assertSee(self::MODAL, false)->assertSee('id="setlist-error-modal"', false);
        $this->patch(route('gig.join', $first), ['guest_picker' => 1])->assertRedirect();
        $this->get(route('artists.index'))->assertOk()->assertDontSee(self::MODAL, false);
    }
}
