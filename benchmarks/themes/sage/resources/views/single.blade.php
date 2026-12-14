{{-- Starter: SingleController with pages/single.twig, or pages/password.twig. --}}
@extends('layouts.app')

@section('content')
  @php(the_post())

  @if (post_password_required())
    @include('partials.password')
  @else
    <article class="post post--single" id="post-{{ get_the_ID() }}">
      <header class="post__header">
        <div class="container">
          <h1 class="post__title">{!! get_the_title() !!}</h1>

          <div class="post__meta">
            <time datetime="{{ get_the_date('c') }}">{{ get_the_date('j F Y') }}</time>
            @if ($author = get_the_author())
              <span class="post__author">
                {{ sprintf(__('by %s', 'starter-theme'), $author) }}
              </span>
            @endif
          </div>
        </div>
      </header>

      @if ($thumbnailId = get_post_thumbnail_id())
        @php($meta = wp_get_attachment_metadata($thumbnailId))
        <figure class="post__thumbnail">
          <img
            src="{!! esc_url((string) wp_get_attachment_image_url($thumbnailId, 'large')) !!}"
            alt="{{ (string) get_post_meta($thumbnailId, '_wp_attachment_image_alt', true) }}"
            width="{{ $meta['width'] ?? '' }}"
            height="{{ $meta['height'] ?? '' }}"
            loading="eager" />
        </figure>
      @endif

      <div class="post__content container">
        <div class="post__body prose">
          @php(the_content())
        </div>
      </div>
    </article>
  @endif
@endsection
