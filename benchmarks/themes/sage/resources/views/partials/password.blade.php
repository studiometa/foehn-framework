{{-- Starter: pages/password.twig. In The Loop. --}}
<article class="page page--password" id="post-{{ get_the_ID() }}">
  <header class="page__header">
    <h1 class="page__title">{!! get_the_title() !!}</h1>
  </header>

  <div class="page__content">
    {!! get_the_password_form() !!}
  </div>
</article>
