<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Models\{Gig, Venue};
use App\Support\LiveEventContext;

class LiveGig
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        if (auth()->check()) {
            $user = auth()->user();
            $user->loadMissing('admin');

            // Background requests and forms belong to the page that issued them,
            // even if another tab/device has since selected a different event.
            if ($request->routeIs('cardapio.*', 'favorites.index', 'recommendations.*',
                    'setlists.*', 'song-requests.*', 'chat.*', 'ratings.*')
                && ($request->headers->has('X-Live-Event') || $request->has('_live_event'))) {
                $key = $request->input('_live_event', $request->header('X-Live-Event'));
                if (! is_string($key))
                    LiveEventContext::reject();
                $user->liveGig = LiveEventContext::resolve($user, $key);
                if ($key !== 'none' && ! $user->liveGig)
                    LiveEventContext::reject();
                $request->attributes->set('live_event_pinned', true);
                if (! $request->ajax() && ! $request->isMethod('GET'))
                    LiveEventContext::remember($user, $user->liveGig);

                return $next($request);
            }

            $user->liveGig = LiveEventContext::selected($user);
            if (! $user->liveGig) {
                $user->checkLiveGig();
                if (! $user->liveGig)
                    $user->checkLiveShow();
            }

            // A venue link may select an event; polling and writes must never do so.
            if ($request->isMethod('GET') && ! $request->ajax()
                && $request->routeIs('home', 'cardapio.index', 'favorites.index') && subdomain())
                $this->checkSubdomain();

            // Preserve the existing single-event entry flow for unjoined users.
            // An existing selection is never replaced by this fallback.
            if (! $user->liveGig && ! $request->ajax())
                $user->tryToJoin(Gig::inSubdomain()->ready()->get());

            if ($request->isMethod('GET') && ! $request->ajax())
                LiveEventContext::remember($user, $user->liveGig);
        }

        return $next($request);
    }

    public function checkSubdomain()
    {
        $gigs = Gig::inSubdomain()->ready()->get();

        if ($gigs->isNotEmpty()) {
            $modal = auth()->user()->forceJoin($gigs);

            if ($gigs->count() == 1 && $gigs->first()->password()->required())
                session()->flash('modal', $modal);
        }
    }
}
