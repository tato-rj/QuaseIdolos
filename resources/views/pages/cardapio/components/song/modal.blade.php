@modal([
	'size' => 'lg', 
	'id' => (($recommended ?? 'no') === 'yes' ? 'recommended-song-' : 'song-').$song->id.'-modal',
	'class' => 'cardapio-song', 
	'data' => ['url' => route('cardapio.modal', $song)]
])
@slot('header')
@include('pages.cardapio.components.song.header')
@endslot

<div class="cardapio-modal-container" data-recommended="{{$recommended ?? 'no'}}"></div>
@endmodal
