<form method="POST" action="{{ route('logout', [], false) }}">
  @csrf
  <button type="submit" class="nav-link bg-outline-secondary rounded-pill px-4 py-1 mb-3 w-100 text-start border-0" style="background: none">
    @fa(['icon' => 'sign-out-alt'])@lang('views/header.logout')
  </button>
</form>
