<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Models\Gig;
use App\Support\GuestEventPicker;

class JoinGig
{
    protected $withModal = [
        'cardapio.index',
        'favorites.index'
    ];
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        if ($request->attributes->get('live_event_pinned')
            || ($request->routeIs('cardapio.index') && GuestEventPicker::choices($request)->count() > 1))
            return $next($request);

        session()->forget('origin');
        // if (auth()->check() && ! auth()->user()->gig()->live()->exists()) {
        if (auth()->check() && ! auth()->user()->liveGigExists()) {
            $gigs = Gig::ready()->live()->get();

            if ($gigs->isEmpty())
                return $next($request);

            if ($request->attributes->get('live_event_left')) {
                if ($request->routeIs('cardapio.index', 'favorites.index'))
                    return $next($request);

                return redirect()->route('gig.select', ['origin' => $this->getOrigin($request)]);
            }

            $modal = auth()->user()->tryToJoin($gigs);

            if ($gigs->count() == 1 && $gigs->first()->password()->required()) {
                if ($this->shouldReturn($request))
                    return redirect($this->getOrigin($request))->with('modal', $modal ?? 'pages.gigs.modals.select');

                session()->flash('modal', $modal);
            }

            if ($gigs->count() > 1 || $gigs->isEmpty() || ! $gigs->first()->isLive()) {
                if ($this->wantsModal() && $this->shouldReturn($request))
                    return redirect($this->getOrigin($request))->with('modal', $modal ?? 'pages.gigs.modals.select');

                return redirect(route('gig.select', ['origin' => $this->getOrigin($request)]));
            }

            // if ($modal)
                // return redirect($this->getOrigin($request))->with('modal', $modal);
        }

        return $next($request);
    }

    public function getOrigin($request)
    {
        if ($request->origin)
            return $request->origin;

        if ($request->method() == 'GET')
            return url()->current();

        return url()->previous();
    }

    public function wantsModal()
    {
        foreach($this->withModal as $routename) {
            if (simpleUrl(url()->previous()) == route($routename)) {
                return true;
            }   
        }
    }

    public function shouldReturn($request)
    {
        return $this->getOrigin($request) == url()->previous();
    }
}
