@form(['method' => 'PATCH', 'url' => route('gig.join', $gig), 'classes' => 'flex-shrink-0'])
    <input type="hidden" name="guest_picker" value="1">
    @if($gig->password()->required())
    @password(['name' => 'password', 'label' => __('models/gig.picker.password'), 'required' => true])
    @endif
    <button type="submit" class="btn btn-secondary">@lang('models/gig.picker.enter')</button>
@endform
