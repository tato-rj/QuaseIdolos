<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Models\Gig;
use App\Support\GuestEventPicker;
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
        $user = $request->user();
        if ($user) {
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

            $key = LiveEventContext::selectedKey($user);
            if ($key === LiveEventContext::OUTSIDE) {
                $user->liveGig = null;
                $request->attributes->set('live_event_left', true);
                return $next($request);
            }

            $user->liveGig = LiveEventContext::resolve($user, $key ?? '');
            if (! $user->liveGig) {
                $user->checkLiveGig();
                // With several live events, a new admin browser must choose its own
                // event before a switch can remove a membership used on another device.
                if ($user->admin && $user->liveGig && Gig::live()->where('id', '!=', $user->liveGig->id)->exists())
                    $user->liveGig = null;
                if (! $user->liveGig)
                    $user->checkLiveShow();
            }

            // A venue link may select an event; polling and writes must never do so.
            $venue = subdomain();
            $chooseEvent = $venue && ! $user->liveGig && GuestEventPicker::choices($request)->count() > 1;
            if ($request->isMethod('GET') && ! $request->ajax()
                && $request->routeIs('home', 'cardapio.index', 'favorites.index') && $venue && ! $chooseEvent)
                $this->checkSubdomain();

            // Preserve the existing single-event entry flow for unjoined users.
            // An existing selection is never replaced by this fallback.
            $pickerEntry = $request->routeIs('gig.entry') || ($request->routeIs('gig.join') && $request->boolean('guest_picker'));
            if (! $user->liveGig && ! $request->ajax() && ! $pickerEntry && ! $chooseEvent) {
                $ready = Gig::inSubdomain()->ready()->get();
                if (! $venue)
                    $request->attributes->set('guest_live_gigs', $ready->where('is_live', true));
                $user->tryToJoin($ready);
            }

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
