{{-- Starter: Error404Controller with pages/404.twig. --}}
@extends('layouts.app')

@section('content')
  <div class="error-404 container">
    <h1>{{ __('Page not found', 'starter-theme') }}</h1>
    <p>
      {{ __('The page you are looking for does not exist or has moved.', 'starter-theme') }}
    </p>
    <a href="{!! esc_url(home_url()) !!}" class="btn btn--primary">
      {{ __('Back to the home page', 'starter-theme') }}
    </a>
  </div>
@endsection
