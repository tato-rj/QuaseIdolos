<?php

namespace App\Http\Controllers;

use Aerni\Spotify\SpotifySeed;
use App\Models\Song;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Spotify;

class RecommendationsController extends Controller
{
    public function choices()
    {
        $choices = Song::visibleArtist()->shouldShow()->forCardapioListing()
            ->withCount('songRequests')->top(30)->get()->shuffle()->take(12);
        abort_if($choices->count() < 5, 404);

        return view('pages.cardapio.components.recommendation.choices', compact('choices'))->render();
    }

    public function get(Request $request)
    {
        $selection = $request->validate([
            'ids' => 'required|array|size:5',
            'ids.*' => 'required|integer|distinct',
        ]);
        $catalog = Song::visibleArtist()->shouldShow();
        $seedIds = (clone $catalog)->whereKey($selection['ids'])
            ->select('spotify_id')->pluck('spotify_id')->filter()->unique();
        $trackIds = $this->recommendedTrackIds($seedIds);

        $catalog->forCardapioListing()->inRandomOrder();
        $song = $trackIds ? (clone $catalog)->whereIn('spotify_id', $trackIds)->first() : null;
        $song = $song ?? $catalog->firstOrFail();

        return view('pages.cardapio.components.recommendation.result', compact('song'))->render();
    }

    private function recommendedTrackIds($seedIds): array
    {
        if ($seedIds->isEmpty() || local() || ! config('spotify.auth.client_id') || ! config('spotify.auth.client_secret'))
            return [];

        try {
            $seed = (new SpotifySeed)->addTracks($seedIds);
            $result = Spotify::recommendations($seed)->limit(50)->get();
            return collect($result['tracks'] ?? [])->pluck('id')->filter()->all();
        } catch (\Throwable $error) {
            Log::warning('Spotify recommendations unavailable.', [
                'exception' => get_class($error),
                'code' => $error->getCode(),
            ]);
            return [];
        }
    }
}
