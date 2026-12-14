{{-- Starter: components/header.twig. --}}
<header class="site-header">
  <div class="container">
    <a href="{!! esc_url(home_url()) !!}" class="site-header__logo" rel="home">{{ $siteName }}</a>

    @if ($headerItems)
      <nav class="site-header__nav" aria-label="{{ __('Main navigation', 'starter-theme') }}">
        <ul>
          @foreach ($headerItems as $item)
            <li class="{{ $item['classes'] }}">
              <a
                href="{!! esc_url($item['link']) !!}"
                @if ($item['external']) target="_blank" rel="noopener"@endif>
                {{ $item['title'] }}
              </a>
            </li>
          @endforeach
        </ul>
      </nav>
    @endif

    {{-- Føhn's languages() is empty without Polylang, and the site has no Polylang. --}}
  </div>
</header>
