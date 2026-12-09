@extends('layouts.app', ['title' => 'Karaokê Ao Vivo'])

@push('header')
<style type="text/css">
.choice-song.selected {
/*	transform: scale(1.1);*/
}

.choice-song.selected .choice-check {
	display: block !important;
}

#cardapio-search input {
	padding-right: 2.75rem;
}

#cardapio-search input::-webkit-search-cancel-button {
	-webkit-appearance: none;
}

#cardapio-search input:placeholder-shown ~ .search-clear,
#cardapio-search input:not(:placeholder-shown) ~ .search-icon {
	visibility: hidden;
}

#cardapio-search .search-clear {
	width: 2.75rem;
}

#cardapio-search button:focus-visible {
	outline: 2px solid #b32743 !important;
	outline-offset: -4px;
}
</style>
@endpush

@section('content')
<div>
	<section class="container mt-4">
		{{-- @pagetitle(['title' => __('views/cardapio.title.text'), 'highlight' => __('views/cardapio.title.highlight')]) --}}

		<div id="cardapio-search" class="text-center">
			@searchbar([
				'submitUrl' => route('cardapio.index'),
				'name' => 'input',
				'url' => route('cardapio.search'),
				'paginate' => true,
				'clearLabel' => __('views/cardapio.reset-btn'),
				'placeholder' => __('views/cardapio.search.placeholder'),
				'target' => 'results'])
		</div>
	</section>

	<section id="results" class="container">
		@include('pages.cardapio.results.table')
	</section>

	<div id="cardapio-browse"@if($songs->isNotEmpty()) hidden @endif>
		<section class="container text-center">
			<div class="mb-4">
				@include('pages.cardapio.components.recommendation.modal')
			</div>
			@auth
			<div class="mb-4">
				<h6>@lang('views/cardapio.suggestion.question')</h6>
				<button class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#suggestion-modal">@lang('views/cardapio.suggestion.btn')</button>
				@include('pages.suggestions.create')
			</div>
			@endauth
		</section>

		<section class="container-fluid">
			@include('pages.cardapio.genres')

			@include('pages.cardapio.artists', ['withlinks' => true])
		</section>
	</div>
</div>

@include('components.scrolltop')
@endsection

@push('scripts')
<script type="text/javascript">
const $browse = $('#cardapio-browse');
const $results = $('#results');

// Each list keeps its own next page while the other list is hidden or replaced.
function enableCardapioScroll($list, selector) {
	if (!$list.length) return;
	const observer = window.IntersectionObserver && new IntersectionObserver(function([entry]) {
		if (entry.isIntersecting) loadNextPage($(entry.target));
	});

	function loadNextPage($pager) {
		if (observer) observer.unobserve($pager[0]);
		const $next = $pager.find('a[rel="next"]');
		$next.parent().hide();
		const $spinner = $('<div class="text-center"><div class="spinner-border opacity-4 text-white"></div></div>');
		$pager.append($spinner);

		$('<div>').load($next.attr('href') + ' ' + selector, function(response, status) {
			if (!$pager[0].isConnected) return;
			const $page = $(this).children(selector);
			if (status === 'error' || !$page.length) {
				$spinner.remove();
				$next.parent().show();
				return;
			}
			$pager.replaceWith($page.children());
			watchNextPage();
		});
	}

	function watchNextPage() {
		const $pager = $list.children('nav');
		const $next = $pager.find('a[rel="next"]').detach();
		if (!$next.length) {
			$pager.remove();
			return;
		}
		$pager.empty().append($('<div>').append($next));
		$next.on('click', function(event) {
			event.preventDefault();
			loadNextPage($pager);
		});
		if (observer) {
			$next.parent().hide();
			observer.observe($pager[0]);
		}
	}

	watchNextPage();
	return observer;
}

enableCardapioScroll($browse.find('.artists-container'), '.artists-container');
let resultsObserver;
$results.on('search:updated', function() {
	if (resultsObserver) resultsObserver.disconnect();
	const $list = $results.find('.results-container');
	$browse.prop('hidden', $list.length > 0);
	resultsObserver = enableCardapioScroll($list, '.results-container');
}).trigger('search:updated');
</script>
<script type="text/javascript">
$(window).scroll(function(){
    if ($(this).scrollTop() > $(this).height()){
       $('#scroll-top').fadeIn('fast');
    }
    else{
       $('#scroll-top').fadeOut('fast');
    }
});

$('#scroll-top button').click(function() {
	window.scroll({
		top: 0, 
		left: 0, 
		behavior: 'smooth'
	});
});
</script>

<script type="text/javascript">
$('#suggestion-modal form').submit(function(e) {
	e.preventDefault();

	let $form = $(this);
	let $button = $form.find('button[type="submit"]');
	let input = {
		artist_name: $form.find('input[name="artist_name"]').val(),
		song_name: $form.find('input[name="song_name"]').val()
	};

	axios.get('{!! route('suggestions.search') !!}', {params: input})
		  .then(function(response) {
		  		if (response.data.length) {
			  		$('#suggestion-matches').html(response.data);
			  		$button.removeLoader();
		  		} else {
		  			e.currentTarget.submit();
		  		}
		  })
		  .catch(function(error) {
		  		alert('Não foi possível fazer a sua pesquisa nesse momento.');
		  		$button.removeLoader();
		  });
});
</script>
<script type="text/javascript">

const challengeRequest = new LatestRequest(axios);
const $challenge = $('#recommendation-container');
const initialChallenge = $challenge.html();

function loadChallenge(url, params, expectedSelector) {
	return challengeRequest.get(url, {params, timeout: 20000}).then(function(response) {
		if (!response) return;

		const $fragment = $('<div>').append($.parseHTML(response.data));
		if (!$fragment.find(expectedSelector).length)
			throw new Error('Missing challenge content');

		return $fragment.contents();
	});
}

function challengeError(error) {
	return error.response && error.response.status === 404
		? 'Não há músicas suficientes para montar o desafio agora.'
		: 'Não foi possível carregar o desafio. Tente novamente.';
}

$('#recommendation-modal').on('show.bs.modal', function() {
	$('#recommended-song-modal').remove();
	$challenge.closest('.modal-dialog').addClass('modal-lg');
	$challenge.html(initialChallenge);

	loadChallenge($(this).data('url'), {}, '.choose-song').then(function(choices) {
		if (!choices) return;
		$('#recommendation-placeholder').hide();
		$('#recommendation-choices').html(choices);
	}).catch(function(error) {
		$challenge.text(challengeError(error));
	});
}).on('hide.bs.modal', function() {
	challengeRequest.cancel();
});

$(document).on('click', '.choose-song', function() {
	if ($('#get-recommendations button').prop('disabled')) return;

	let $selection = $(this).closest('.choice-song');

	if ($('#get-recommendations').is(':visible') && ! $selection.hasClass('selected'))
		$(this).animateCSS('shakeX');
	
	if ($('.choice-song.selected').length < 5 || $selection.hasClass('selected')) {
		$selection.toggleClass('selected border');
	}

	if ($('.choice-song.selected').length == 5) {
		$('#get-recommendations').bind('beforeShow', function() {
			$('.choice-song').not('.selected').addClass('opacity-6');
		}).show();
	} else {
		$('#get-recommendations').hide();
		$('.choice-song').not('.selected').removeClass('opacity-6');
	}
});

$(document).on('click', '#get-recommendations button', function() {
	let $button = $(this);
	let ids = []

	$button.addLoader();

	stop(true);

	$('.choice-song.selected').each(function() {
		ids.push($(this).data('id'));
	})

	loadChallenge($button.data('url'), {ids}, '#recommendation-choose').then(function(result) {
		if (!result) return;
		$challenge.closest('.modal-dialog').removeClass('modal-lg');
		$challenge.html(result);
		$('#recommended-song-modal').appendTo('body');
	}).catch(function(error) {
		$button.removeLoader();
		popup('error', challengeError(error));
	});
});

</script>
<script type="text/javascript">
let audio = new Audio;

$(document).on('click', 'button.preview-song', function() {
	let $icon = $(this).find('i');
	let src = $(this).attr('data-src');

	if (src) {
		$('.preview-song i').not($icon).removeClass('fa-pause').addClass('fa-play');

		stop();

		if ($icon.hasClass('fa-play'))
			play(src);

		$icon.toggleClass('fa-play fa-pause');
	}
});

function stop(all = false) {
  audio.pause;
  audio.src = null;

  if (all)
	  $('.preview-song i').removeClass('fa-pause').addClass('fa-play');
}

function play(src) {
  audio.src = src;
  audio.play();
}

$('.modal').on('hide.bs.modal show.bs.modal', function() {
	stop(true);
});
</script>
@endpush
