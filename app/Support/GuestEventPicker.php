<?php

namespace App\Support;

use App\Models\{Gig, User};
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Laravel\Fortify\Http\Controllers\{AuthenticatedSessionController, RegisteredUserController};

class GuestEventPicker
{
    public static function submittedId(Request $request): ?string
    {
        $id = $request->post('guest_event');
        if (! is_string($id) || ! ctype_digit($id))
            return null;

        return in_array($request->route()->getActionName(), [
            AuthenticatedSessionController::class.'@store',
            RegisteredUserController::class.'@store',
        ], true) ? $id : null;
    }

    public static function intendedId(Request $request): ?string
    {
        $intended = rtrim(explode('?', $request->session()->get('url.intended', ''), 2)[0], '/');
        $id = basename($intended);

        return ctype_digit($id) && $intended === route('gig.entry', $id) ? $id : null;
    }

    public static function completeLoginSelection(Request $request, Gig $gig): bool
    {
        $user = $request->user();
        $selection = $request->session()->get('guest_event_entry');
        if ($selection !== ['user_id' => $user->id, 'gig_id' => (string) $gig->id])
            return false;

        $request->session()->forget('guest_event_entry');
        if ($user->banned() || ! self::canEnterWithoutPassword($user, $gig))
            return false;

        try {
            $user->join($gig, function ($event) use ($user) {
                // The event may have paused, closed or gained a password during authentication.
                if (! self::canEnterWithoutPassword($user, $event))
                    throw new AuthorizationException();

                Gate::forUser($user)->authorize('join', $event);
            });
        } catch (AuthorizationException $exception) {
            return false;
        }

        return true;
    }

    public static function visibleTo(User $user, Gig $gig): bool
    {
        return ! $gig->sandbox() || $user->admin || $user->isTester();
    }

    private static function canEnterWithoutPassword(User $user, Gig $gig): bool
    {
        return $gig->isLive() && ! $gig->isPaused() && ! $gig->password()->required() && self::visibleTo($user, $gig);
    }

    public static function intendedPublicGig(Request $request): ?Gig
    {
        $id = self::intendedId($request);

        return $id ? Gig::public()->where('is_test', false)->with('venue:id,name')->find($id, ['id', 'name', 'venue_id']) : null;
    }

    public static function choices(Request $request)
    {
        $user = $request->user();
        if (! $request->isMethod('GET') || $request->ajax() || $request->expectsJson() || ($user && $user->liveGig))
            return collect();

        if ($request->routeIs('gig.entry') ||
            ($request->routeIs('login', 'register', 'password.*', 'two-factor.login') && self::intendedId($request)))
            return collect();

        // The middleware and the layout share this read only within this request.
        if (! $request->attributes->has('guest_live_gigs')) {
            $query = Gig::ready()->live();
            if (! $user)
                $query->public();

            $columns = ['id', 'name', 'venue_id', 'is_paused'];
            if ($user)
                $columns[] = 'password';

            $request->attributes->set('guest_live_gigs', $query->get($columns));
        }

        return $request->attributes->get('guest_live_gigs');
    }
}
