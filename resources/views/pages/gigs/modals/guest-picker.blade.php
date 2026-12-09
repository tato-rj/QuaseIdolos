@php($guestLiveGigs->loadMissing('venue:id,name'))
@modal(['title' => __('models/gig.picker.title'), 'id' => 'guest-live-gigs-modal', 'autoshow' => true])
    <p class="text-left mb-3">@lang('models/gig.picker.message', ['count' => $guestLiveGigs->count()])</p>
    <ul class="list-unstyled mb-0">
        @foreach($guestLiveGigs as $gig)
        <li class="d-flex align-items-center justify-content-between rounded bg-white p-3 {{$loop->last ? '' : 'mb-2'}}">
            <div class="text-left text-primary text-break mr-2">
                <h5 class="no-stroke mb-0">{{$gig->name()}}</h5>
                @if($gig->name() !== $gig->venue->name)
                <small>{{$gig->venue->name}}</small>
                @endif
                @if($gig->isPaused())
                <small class="d-block text-muted">@lang('models/gig.picker.paused')</small>
                @endif
            </div>
            @if($gig->isPaused())
            <button type="button" class="btn btn-secondary flex-shrink-0" disabled>@lang('models/gig.picker.enter')</button>
            @elseif(auth()->check() && ! $gig->password()->required())
            @include('pages.gigs.join.entry-form')
            @elseif((request()->routeIs('gig.entry') && $gig->is(request()->route('gig')))
                || (request()->routeIs('login', 'register', 'password.*') && session('url.intended') === route('gig.entry', $gig)))
            <button type="button" class="btn btn-secondary flex-shrink-0" data-bs-dismiss="modal">@lang('models/gig.picker.enter')</button>
            @else
            <a href="{{route('gig.entry', $gig)}}" class="btn btn-secondary flex-shrink-0">@lang('models/gig.picker.enter')</a>
            @endif
        </li>
        @endforeach
    </ul>
@endmodal
