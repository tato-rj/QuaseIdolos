<?php

namespace App\Http\Middleware;

use App\Models\Gig;
use App\Support\GuestEventPicker;
use Closure;
use Illuminate\Http\Request;

class JoinSelectedGigAfterLogin
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user())
            return $next($request);

        // A different tab may have changed the session since this form was rendered.
        $submitted = GuestEventPicker::submittedId($request);
        if ($submitted !== null)
            redirect()->setIntendedUrl(route('gig.entry', $submitted));

        // Fortify consumes the intended URL on successful login or registration.
        $id = GuestEventPicker::intendedId($request);
        $response = $next($request);

        if (! $id || ! $response->isRedirect(route('gig.entry', $id)))
            return $response;

        if (! $request->user())
            return $response;

        $gig = Gig::find($id);
        if (! $gig || ! GuestEventPicker::completeLoginSelection($request, $gig))
            return $response;

        return $response->setTargetUrl(route('cardapio.index'))->with('modal', 'pages.gigs.welcome.modal');
    }
}
