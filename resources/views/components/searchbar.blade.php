<div class="row">
	<div class="{{$sizes ?? 'col-lg-5 col-md-8 col-12'}} mx-auto d-flex">
		<form class="form-borderless mb-4 mx-0 w-100"
			@isset($submitUrl)
				action="{{$submitUrl}}" method="get" role="search"
			@else
				onsubmit="return false;"
			@endisset
		>
				<div class="position-relative w-100 align-items-center">
					<input type="{{isset($submitUrl) ? 'search' : 'text'}}" name="{{$name ?? 'search'}}"
						@isset($submitUrl) enterkeyhint="search" aria-label="{{$placeholder}}" @endisset
						data-url="{{$url ?? null}}" data-target="#{{$target ?? null}}" data-paginate="{{$paginate ?? null}}" data-table="{{$table ?? null}}"
						value="{{request()->input}}" autocomplete="off" placeholder="{{$placeholder}}" class="form-control">
					@isset($submitUrl)
					<button type="submit" class="search-icon btn-raw position-absolute px-2 h-100 d-center top-0 end-0" aria-label="{{$placeholder}}">@fa(['icon' => 'search', 'fa_color' => 'primary'])</button>
					@else
					<div class="search-icon position-absolute px-2 h-100 d-center" style="right: 0; top: 0;">@fa(['icon' => 'search', 'fa_color' => 'primary'])</div>
					@endisset
					@isset($clearLabel)
					<button type="button" class="search-clear btn-raw position-absolute top-0 end-0 h-100 rounded-pill" aria-label="{{$clearLabel}}">
						@fa(['icon' => 'times', 'fa_color' => 'primary', 'mr' => 0])
					</button>
					@endisset
				</div>
				{{-- <button class="btn-raw text-primary-dark rounded-circle d-center no-stroke" style="width: 44.8px; height: 44.8px; background: rgba(255,255,255,0.2);">@fa(['icon' => 'sliders-h', 'mr' => 0])</button> --}}
		</form>
	</div>
</div>
