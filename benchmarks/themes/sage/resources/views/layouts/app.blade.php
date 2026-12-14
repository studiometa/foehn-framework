{{-- Starter: layouts/base.twig. --}}
<!DOCTYPE html>
<html @php(language_attributes())>
  <head>
    <meta charset="{{ get_bloginfo('charset') }}" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    @php(wp_head())
  </head>
  <body class="{{ implode(' ', get_body_class()) }}">
    @php(wp_body_open())

    <a class="skip-link screen-reader-text" href="#main">{{ __('Skip to content', 'starter-theme') }}</a>

    @include('sections.header')

    <main id="main" class="site-main">
      @yield('content')
    </main>

    @include('sections.footer')

    @php(wp_footer())
  </body>
</html>
