<?php

namespace App\Http\Middleware;

use App\Models\Gig;
use App\Support\GuestEventPicker;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Laravel\Fortify\Http\Controllers\{AuthenticatedSessionController, RegisteredUserController};

class JoinSelectedGigAfterLogin
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user())
            return $next($request);

        // A different tab may have changed the session since this form was rendered.
        $submitted = $request->post('guest_event');
        $credentialsForm = in_array($request->route()->getActionName(), [
            AuthenticatedSessionController::class.'@store',
            RegisteredUserController::class.'@store',
        ], true);
        if ($credentialsForm && is_string($submitted) && ctype_digit($submitted))
            redirect()->setIntendedUrl(route('gig.entry', $submitted));

        // Fortify consumes the intended URL on successful login or registration.
        $id = GuestEventPicker::intendedId($request);
        $response = $next($request);

        if (! $id || ! $response->isRedirect(route('gig.entry', $id)))
            return $response;

        $user = $request->user();
        if (! $user || $user->banned())
            return $response;

        $gig = Gig::find($id);
        if (! $gig || ! $this->canJoinFromLogin($gig))
            return $response;

        $user->join($gig, function ($event) use ($response) {
            if (! $this->canJoinFromLogin($event) || Gate::denies('join', $event))
                throw new HttpResponseException($response);
        });

        return $response->setTargetUrl(route('cardapio.index'))->with('modal', 'pages.gigs.welcome.modal');
    }

    private function canJoinFromLogin(Gig $gig): bool
    {
        // Never use the account password submitted to Fortify as an event password.
        return $gig->isLive() && ! $gig->isPaused() && ! $gig->isPrivate()
            && ! $gig->sandbox() && ! $gig->password()->required();
    }
}
