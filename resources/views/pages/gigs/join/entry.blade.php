@extends('layouts.app', ['title' => $gig->name()])

@section('content')
<section class="container">
    <div class="row">
        <div class="col-lg-4 col-md-6 col-11 mx-auto text-center">
            @pagetitle(['title' => $gig->name()])
            @if(! $gig->isLive() || $gig->isPaused())
            <p>{{$gig->isLive() ? __('models/gig.picker.on_break') : __('models/gig.picker.closed')}}</p>
            <a href="{{route('gig.select')}}" class="btn btn-secondary">@lang('models/gig.picker.choose')</a>
            @else
            @include('pages.gigs.join.entry-form')
            @endif
        </div>
    </div>
</section>
@endsection
