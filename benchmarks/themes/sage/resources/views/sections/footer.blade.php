{{-- Starter: components/footer.twig. --}}
<footer class="site-footer">
  <div class="container">
    @if ($footerItems)
      <nav class="site-footer__nav" aria-label="{{ __('Footer navigation', 'starter-theme') }}">
        <ul>
          @foreach ($footerItems as $item)
            <li><a href="{!! esc_url($item['link']) !!}">{{ $item['title'] }}</a></li>
          @endforeach
        </ul>
      </nav>
    @endif

    <p class="site-footer__copy">
      &copy; {{ date('Y') }} {{ $siteName }}. {{ __('All rights reserved.', 'starter-theme') }}
    </p>

    @if ($legalItems)
      <nav class="site-footer__legal" aria-label="{{ __('Legal notices', 'starter-theme') }}">
        <ul>
          @foreach ($legalItems as $item)
            <li><a href="{!! esc_url($item['link']) !!}">{{ $item['title'] }}</a></li>
          @endforeach
        </ul>
      </nav>
    @endif
  </div>
</footer>
