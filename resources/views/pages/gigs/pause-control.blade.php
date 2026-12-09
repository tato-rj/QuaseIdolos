<div class="d-flex justify-content-between align-items-end mb-3">
	<h6 class="m-0">{!! $gig->status()->get() !!}</h6>
	<form method="POST" action="{{route('gig.pause', $gig)}}">
		@csrf
		<button type="submit" class="btn btn-sm btn-secondary" aria-label="{{$gig->isPaused() ? 'Retomar evento' : 'Pausar evento'}}">
			@fa(['icon' => $gig->isPaused() ? 'play' : 'pause', 'mr' => 0])
		</button>
	</form>
</div>
