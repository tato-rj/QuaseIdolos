@isset($selectedGig)
    <p class="text-center mb-3">{{ __('models/gig.picker.selected', ['name' => $selectedGig->name()]) }}</p>
    <input type="hidden" name="guest_event" value="{{$selectedGig->id}}">
@endisset
