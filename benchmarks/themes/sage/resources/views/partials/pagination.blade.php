{{-- Starter: components/pagination.twig. --}}
@if ($pagination)
  <nav class="pagination" aria-label="{{ __('Pagination', 'starter-theme') }}">
    @if ($pagination['prev'])
      <a href="{!! esc_url($pagination['prev']) !!}" class="pagination__prev" aria-label="{{ __('Previous page', 'starter-theme') }}">
        {!! $arrowLeft !!} {{ __('Previous', 'starter-theme') }}
      </a>
    @endif

    <ul class="pagination__pages">
      @foreach ($pagination['pages'] as $page)
        <li>
          @if ($page['current'])
            <span class="pagination__page pagination__page--current" aria-current="page">
              {{ $page['title'] }}
            </span>
          @else
            <a href="{!! esc_url($page['link']) !!}" class="pagination__page">{!! $page['title'] !!}</a>
          @endif
        </li>
      @endforeach
    </ul>

    @if ($pagination['next'])
      <a href="{!! esc_url($pagination['next']) !!}" class="pagination__next" aria-label="{{ __('Next page', 'starter-theme') }}">
        {{ __('Next', 'starter-theme') }} {!! $arrowRight !!}
      </a>
    @endif
  </nav>
@endif
