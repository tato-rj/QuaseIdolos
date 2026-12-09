@if($songs->isNotEmpty() && !request()->filled('input'))
<div class="text-center">
	<button id="clear-results" class="btn btn-secondary mb-3">@fa(['icon' => 'eraser'])@lang('views/cardapio.reset-btn')</button>
</div>
@elseif($songs->isEmpty() && request()->filled('input'))
<p class="text-center" role="status">@lang('views/table.total') 0 @choice('música|músicas', 0)</p>
@endif

@responsiveTable([
	'legend' => 'música|músicas',
	'rows' => $songs,
	'view' => 'pages.cardapio.results.row'
])

