{{-- Starter: PageController with pages/page.twig, or pages/password.twig. --}}
@extends('layouts.app')

@section('content')
  @php(the_post())

  @if (post_password_required())
    @include('partials.password')
  @else
    <article class="page" id="page-{{ get_the_ID() }}">
      <header class="page__header">
        <h1 class="page__title">{!! get_the_title() !!}</h1>
      </header>

      <div class="page__content">
        @php(the_content())
      </div>
    </article>
  @endif
@endsection
