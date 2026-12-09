<?php

namespace App\Support;

use App\Models\{EventModel, User};

class LiveEventContext
{
    public const OUTSIDE = 'outside';

    public static function reject(): void
    {
        if (request()->ajax() || request()->expectsJson())
            abort(409, 'Esse evento não está aberto');

        throw new \App\Exceptions\SetlistException('Esse evento não está aberto', 409);
    }

    public static function key(?EventModel $event): string
    {
        return $event ? ($event->isKareoke() ? 'gig:' : 'show:').$event->id : 'none';
    }

    public static function resolve(User $user, string $key): ?EventModel
    {
        if (! preg_match('/^(gig|show):([1-9][0-9]*)$/', $key, $matches))
            return null;

        $events = $matches[1] === 'gig'
            ? $user->gig()->wherePivotNull('created_at')
            : $user->shows();

        return $events->live()->whereKey($matches[2])->first();
    }

    public static function selectedKey(User $user): ?string
    {
        // Laravel saves the whole session after each request. A late background
        // response can overwrite its old selection, so prefer the browser's
        // encrypted selection cookie, which background responses never rewrite.
        $cookie = request()->cookie('live_event');
        $selection = is_string($cookie) ? json_decode($cookie, true) : session('live_event', []);

        return ($selection['user_id'] ?? null) == $user->id ? ($selection['key'] ?? null) : null;
    }

    public static function remember(User $user, ?EventModel $event): void
    {
        $key = $event === null && static::selectedKey($user) === self::OUTSIDE ? self::OUTSIDE : static::key($event);
        static::store($user, $key);
    }

    public static function rememberExit(User $user): void
    {
        static::store($user, self::OUTSIDE);
    }

    private static function store(User $user, string $key): void
    {
        $selection = ['user_id' => $user->id, 'key' => $key];
        session(['live_event' => $selection]);
        $cookie = json_encode($selection);
        if (request()->cookie('live_event') !== $cookie)
            cookie()->queue(cookie('live_event', $cookie));
    }
}
