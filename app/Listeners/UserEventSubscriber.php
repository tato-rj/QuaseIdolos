<?php

namespace App\Listeners;

use App\Support\GuestEventPicker;
use Illuminate\Auth\Events\{Login, Registered};
use App\Mail\Users\WelcomeEmail;
use App\Events\GigFinished;

class UserEventSubscriber
{
    public function handleUserRegistration($event)
    {
       \Mail::to($event->user->email)->queue(new WelcomeEmail($event->user));
    }

    public function rememberEventEntry(Login $event)
    {
        $request = request();
        if (! $request->hasSession() || $event->guard !== 'web')
            return;

        $id = GuestEventPicker::submittedId($request) ?? GuestEventPicker::intendedId($request);
        $request->session()->forget('guest_event_entry');
        if ($id !== null) {
            // Keep the authenticated choice until the matching entry consumes it, even across intervening reads.
            $request->session()->put('guest_event_entry', ['user_id' => $event->user->id, 'gig_id' => $id]);
            redirect()->setIntendedUrl(route('gig.entry', $id));
        }
    }

    public function subscribe($events)
    {
        return [
            Login::class => 'rememberEventEntry',
            Registered::class => 'handleUserRegistration',
            // GigFinished::class => 'sendWinnerEmail'
        ];
    }
}
