<?php

namespace App\Support;

use App\Models\Gig;
use Illuminate\Http\Request;

class GuestEventPicker
{
    public static function intendedId(Request $request): ?string
    {
        $intended = $request->session()->get('url.intended', '');
        $id = basename($intended);

        return ctype_digit($id) && $intended === route('gig.entry', $id) ? $id : null;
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
