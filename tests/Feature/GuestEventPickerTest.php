<?php

namespace Tests\Feature;

use App\Models\{Gig, SocialAccount, User};
use Laravel\Socialite\Facades\Socialite;
use Tests\AppTest;

class GuestEventPickerTest extends AppTest
{
    private const MODAL = 'id="guest-live-gigs-modal"';

    /** @test */
    public function visitors_see_the_current_public_live_choices_once_on_entry()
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

        $this->get(route('home'))->assertOk()->assertDontSee(self::MODAL, false);
        Gig::factory()->live()->paused()->create();
        $this->get(route('home'))->assertOk()->assertSee(self::MODAL, false)
            ->assertSee('Temos 3 eventos simultâneos.')->assertSee('Pausado');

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
        $this->post(route('login'), ['email' => $user->email, 'password' => 'guest-password'])->assertRedirect($entry);
        $this->get($entry)->assertOk()->assertSee($chosen->name)->assertSee('Senha do evento')
            ->assertSee(route('gig.join', $chosen))->assertDontSee(route('gig.join', $first));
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
    public function venue_links_background_reads_and_admins_keep_their_existing_flow()
    {
        $first = Gig::factory()->live()->create();
        Gig::factory()->live()->create();
        $home = route('home');
        $this->get('http://'.$first->venue->uid.'.quaseidolos.test/')->assertDontSee(self::MODAL, false);
        $this->get($home, ['X-Requested-With' => 'XMLHttpRequest'])->assertDontSee(self::MODAL, false);
        $this->get($home)->assertSee(self::MODAL, false);
        session()->forget('offered_live_gigs');
        $this->signIn($this->admin);
        $this->get(route('home'))->assertOk()->assertDontSee(self::MODAL, false);
    }
}
