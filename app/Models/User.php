<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Support\Collection;
use App\Support\LiveEventContext;
use App\Models\Traits\{Searchable, Rateable, Locateable, Archiveable, HasAvatar, Sortable, Chateable};

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, Searchable, Rateable, Locateable, Archiveable, HasAvatar, Sortable, Chateable;

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'banned_at' => 'datetime',
        'has_ratings' => 'boolean',
        'participates_in_chat' => 'boolean'
    ];

    protected $appends = ['firstName'];

    protected static function booted()
    {
        self::creating(function(User $user) {
            $user->locale = app()->getLocale();
        });
    }

    public function socialAccounts()
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function favorites()
    {
        return $this->belongsToMany(Song::class, 'favorites', 'user_id', 'song_id')
                    ->with(['artist'])
                    ->withTimestamps()
                    ->orderBy('favorites.created_at', 'DESC');
    }

    public function blocked()
    {
        return $this->hasMany(BlockedUser::class, 'by_id');
    }

    public function songRequests()
    {
        return $this->hasMany(SongRequest::class)->with(['song', 'user']);
    }

    public function invitations()
    {
        return $this->hasMany(Invitation::class);
    }

    public function invitationsSung()
    {
        return $this->invitations()->whereHas('songRequest', function($q) {
            $q->whereNotNull('finished_at')->orderBy('finished_at', 'DESC');
        });
    }

    public function participations()
    {
        return $this->hasMany(Participant::class);
    }

    public function receivedMessages()
    {
        return $this->hasMany(Chat::class, 'to_id');
    }

    public function sentMessages()
    {
        return $this->hasMany(Chat::class, 'from_id');
    }

    public function suggestions()
    {
        return $this->hasMany(Suggestion::class);
    }

    public function shows()
    {
        return $this->belongsToMany(Show::class);
    }

    public function ratings()
    {
        return $this->hasManyThrough(Rating::class, SongRequest::class);
    }

    public function ratingsGiven()
    {
        return $this->hasMany(Rating::class);
    }

    public function ban()
    {
        return $this->update(['banned_at' => now()]);
    }

    public function unban()
    {
        return $this->update(['banned_at' => null]);
    }

    public function rate(SongRequest $songRequest, $score)
    {
        $attempt = Rating::from($this)->for($songRequest);
    
        if ($attempt->exists() && $attempt->first()->tooManyAttempts())
            abort(429, 'Você não pode mais mudar esse voto'); 

        $rating = Rating::updateOrCreate([
            'user_id' => $this->id,
            'song_request_id' => $songRequest->id
        ], ['score' => $score]);

        $rating->increment('attempts');

        return $rating;
    }

    public function ratingFor(SongRequest $songRequest)
    {
        $rating = $this->ratingsGiven()->where('song_request_id', $songRequest->id)->first();

        return $rating ? $rating->score : null;
    }

    public function admin()
    {
        return $this->hasOne(Admin::class);
    }

    public function isSuperAdmin()
    {
        return $this->admin()->exists() && $this->admin()->first()->isSuperAdmin();    
    }

    public function isRegularAdmin()
    {
        return $this->admin()->exists() && ! $this->admin()->first()->isSuperAdmin();    
    }

    public function gig()
    {
        return $this->belongsToMany(Gig::class, 'participants');
    }

    public function checkLiveShow()
    {
        if ($this->admin)
            $this->liveGig = $this->shows()->live()->first() ?? $this->liveGig;
    }

    public function checkLiveGig()
    {
        // Confirmed participation is history, not the currently selected event.
        $this->liveGig = $this->gig()->wherePivotNull('created_at')->live()
            ->orderByDesc('participants.id')->first();
    }

    public function liveGigExists()
    {
        return $this->liveGig;
    }

    public function read(Collection $chat)
    {
        $chat->each(function($message, $index) {
            if ($this->is($message->to) && ! $message->isRead())
                $message->markAsRead();
        });
    }

    public function guessGender()
    {
        $this->update(['gender' => gender($this->first_name)->guess()]);
    }

    public function hasGender()
    {
        return $this->gender == 'male' || $this->gender == 'female';
    }

    public function getGenderPtAttribute()
    {
        $genders = ['male' => 'Masculino', 'female' => 'Feminino', 'unknown' => ''];

        return $genders[$this->gender] ?? null;
    }

    public function getGenderColorAttribute()
    {
        $colors = ['male' => 'blue', 'female' => 'pink'];

        return $colors[$this->gender] ?? null;
    }

    public function scopeFemale($query)
    {
        return $query->where('gender', 'female');
    }

    public function scopeMale($query)
    {
        return $query->where('gender', 'male');
    }

    public function scopeWithSocialAccount($query, $provider)
    {
        return $query->whereHas('socialAccounts', function($q) use ($provider) {
            $q->provider($provider);
        });
    }

    public function scopeWithoutSocialAccounts($query)
    {
        return $query->doesntHave('socialAccounts');
    }

    public function isArthur()
    {
        return $this->email == 'arthurvillar@gmail.com';
    }

    public function withMembershipLock(callable $callback)
    {
        // Membership/submission writers take the user lock first, then event
        // locks in ID order. Queue validation/mutation still requires the event lock.
        return $this->getConnection()->transaction(function () use ($callback) {
            $this->newQuery()->whereKey($this->id)->lockForUpdate()->firstOrFail();

            return $callback();
        }, 3);
    }

    public function join(EventModel $gig, callable $validate = null)
    {
        $cancelled = [];
        $event = $this->withMembershipLock(function () use ($gig, $validate, &$cancelled) {
            $cancelled = [];
            $leaving = $this->gigsToLeave($gig);
            $ids = $leaving->concat([$gig->id])->unique()->sort()->values();
            $locked = collect();
            foreach (Gig::whereIn('id', $ids)->orderBy('id')->get() as $candidate) {
                $locked->put($candidate->id, $candidate->withSetlistLock(function ($fresh) { return $fresh; }));
            }
            $target = $locked->get($gig->id);
            abort_unless($target, 404);
            if ($validate)
                $validate($target);

            foreach ($locked as $previous) {
                if ($previous->is($target))
                    continue;
                if ($this->admin && ! Participant::in($previous)->by($this)->unconfirmed()->exists()) {
                    // A competing switch may already have moved this browser out of the source.
                    if ($previous->isLive() && ! Participant::in($target)->by($this)->unconfirmed()->exists())
                        LiveEventContext::reject();
                    continue;
                }
                $cancelled = array_merge($cancelled, $this->cancelWaitingIn($previous));
            }
            if ($leaving->isNotEmpty())
                Participant::by($this)->unconfirmed()->whereIn('gig_id', $leaving)->delete();

            // Attaching membership must not save a stale copy of the event itself.
            $this->gig()->syncWithoutDetaching([$target->id => ['created_at' => null]]);

            return $target;
        });
        $this->liveGig = $event;
        if (auth()->id() == $this->id)
            LiveEventContext::remember($this, $event);
        $this->broadcastCancellations($cancelled);

        return $event;
    }

    private function gigsToLeave(EventModel $target): Collection
    {
        if ($this->admin) {
            // A browser switch exits its selected gig. Other devices can have independent memberships.
            $key = $this->is(auth()->user()) ? LiveEventContext::selectedKey($this) : null;
            if (preg_match('/^gig:([1-9][0-9]*)$/', $key ?? '', $match) && $match[1] != $target->id)
                return collect([(int) $match[1]]);

            return collect();
        }

        return Participant::by($this)->unconfirmed()->where('gig_id', '!=', $target->id)->pluck('gig_id')
            ->merge($this->songRequests()->waiting()->where('gig_id', '!=', $target->id)->pluck('gig_id'));
    }

    public function leave(EventModel $gig)
    {
        $cancelled = $this->withMembershipLock(function () use ($gig) {
            return $gig->withSetlistLock(function ($event) {
                $cancelled = $this->cancelWaitingIn($event);
                Participant::in($event)->by($this)->unconfirmed()->delete();

                return $cancelled;
            });
        });
        if ($this->liveGig && $this->liveGig->is($gig))
            $this->liveGig = null;
        if (! $this->liveGig && $this->is(auth()->user()))
            LiveEventContext::rememberExit($this);
        $this->broadcastCancellations($cancelled);
    }

    protected function cancelWaitingIn(Gig $gig): array
    {
        $cancelled = $gig->setlist()->where('user_id', $this->id)->waiting()->with('song')->get();
        foreach ($cancelled as $entry) {
            $entry->setRelation('gig', $gig);
            $entry->cancel();
            $gig->updateSet(true);
        }
        if ($cancelled->isNotEmpty())
            $gig->sortSetlist();

        return $cancelled->all();
    }

    protected function broadcastCancellations(array $entries): void
    {
        foreach ($entries as $entry) {
            try {
                \App\Events\SongCancelled::dispatch($entry);
            } catch (\Exception $e) {
                report($e);
            }
        }
    }

    public function joined(EventModel $gig)
    {
        return $this->liveGig && $this->liveGig->is($gig);
    }

    public function banned()
    {
        return ! is_null($this->banned_at);
    }

    public function tryToJoin($gigs)
    {
        if (request()->attributes->get('live_event_pinned') || request()->attributes->get('live_event_left')
            || $this->liveGig || $this->banned())
            return null;

        if ($gigs->count() == 1 && $gigs->first()->isLive()){
            if (! $gigs->first()->password()->required()) {
                $this->joinAutomatically($gigs->first());
                return 'pages.gigs.welcome.modal';
            } else {
                return 'pages.gigs.modals.password';
            }
        }
    }

    public function forceJoin($gigs)
    {
        if ($this->banned())
            return null;

        if ($gigs->count() == 1 && $gigs->first()->isLive()) {
            $current = $this->liveGig;

            if ($current && $current->is($gigs->first()))
                return null;

            if (! $gigs->first()->password()->required()) {
                $this->joinAutomatically($gigs->first());
                return 'pages.gigs.welcome.modal';
            } else {
                return 'pages.gigs.modals.password';
            }
        }
    }

    protected function joinAutomatically(Gig $gig)
    {
        return $this->join($gig, function ($event) {
            if (! $event->isLive() || $event->password()->required())
                \App\Support\LiveEventContext::reject();
        });
    }

    public function scopeByEmail($query, $email = null)
    {
        return $query->whereNotNull('email')->where('email', $email);
    }

    public function scopeTeam($query)
    {
        return $query->has('admin')->where('id', '!=', 1);
    }

    public function scopeGuests($query)
    {
        return $query->doesntHave('admin');
    }

    public function scopeRanking($query)
    {
        return $query->has('ratings')->withAvg('ratings', 'score')->orderBy('ratings_avg_score', 'desc');
    }

    public function getInitialAttribute()
    {
        return $this->name[0];
    }

    public function getFirstNameAttribute()
    {
        return explode(' ', $this->name)[0];
    }

    public function requestedTonight(Song $song)
    {
        return $this->songRequests()
                    ->forGig($this->liveGig)
                    ->where('created_at', '>=', now()->subHours(12))
                    ->where('song_id', $song->id)->exists();
    }

    public function favorited(Song $song)
    {
        return Favorite::bySong($song)->byUser($this)->exists();
    }

    public function sung(Song $song)
    {
        return $this->songRequests()->whereNotNull('finished_at')->where(['song_id' => $song->id])->exists();
    }

    public function requestsSung()
    {
        return $this->songRequests()->whereNotNull('finished_at')->orderBy('finished_at', 'DESC');
    }

    public function requestsWaiting()
    {
        return $this->songRequests->whereNull('finished_at');
    }

    public function hasAvatar()
    {
        return (bool) $this->avatar_url;
    }

    public function hasOwnAvatar()
    {
        return $this->hasAvatar() && ! \Str::contains($this->avatar_url, 'http');
    }

    public function hasOwnLogin()
    {
        return (bool) $this->email && $this->password;
    }

    public function avatar()
    {
        if ($this->hasOwnAvatar())
            return $this->coverImage('avatar_url');

        return $this->avatar_url;
    }

    public function isTester()
    {
        return str_contains($this->email, '@email');
    }
}
