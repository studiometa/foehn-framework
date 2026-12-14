{{-- Starter: components/card-post.twig. In The Loop. --}}
<article class="card-post">
  @if ($thumbnailId = get_post_thumbnail_id())
    <figure class="card-post__thumbnail">
      <a href="{!! esc_url(get_permalink()) !!}">
        <img
          src="{!! esc_url((string) wp_get_attachment_image_url($thumbnailId, 'card')) !!}"
          alt="{{ (string) get_post_meta($thumbnailId, '_wp_attachment_image_alt', true) }}"
          loading="lazy"
          width="400"
          height="300" />
      </a>
    </figure>
  @endif

  <div class="card-post__content">
    <h3 class="card-post__title"><a href="{!! esc_url(get_permalink()) !!}">{!! get_the_title() !!}</a></h3>

    <time class="card-post__date" datetime="{{ get_the_date('c') }}">{{ get_the_date('j F Y') }}</time>

    {{-- As in the starter: no excerpt for a protected post. The "Read More" link is the one Timber adds. --}}
    @if ($excerpt = post_password_required() ? '' : get_the_excerpt())
      <p class="card-post__excerpt">
        {!! $excerpt !!} <a href="{!! esc_url(get_permalink()) !!}" class="read-more">Read More</a>
      </p>
    @endif
  </div>
</article>
