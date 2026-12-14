{{-- Starter: ArchiveController with pages/archive.twig and sections/posts.twig. --}}
@extends('layouts.app')

@section('content')
  <div class="archive">
    <header class="archive__header container">
      <h1 class="archive__title">{!! get_the_archive_title() !!}</h1>

      @if ($description = get_the_archive_description())
        <div class="archive__description">
          {!! $description !!}
        </div>
      @endif
    </header>

    <div class="archive__posts container">
      {{-- Føhn's foehn_section(): the section's template in its wrapper. --}}
      <div id="foehn-section-posts" data-foehn-section="posts">
        @if (have_posts())
          <div class="grid grid--3">
            @while (have_posts()) @php(the_post())
              @include('partials.card-post')
            @endwhile
          </div>

          @include('partials.pagination')
        @else
          <p>
            {{ __('No posts found.', 'starter-theme') }}
          </p>
        @endif
      </div>
    </div>
  </div>
@endsection
