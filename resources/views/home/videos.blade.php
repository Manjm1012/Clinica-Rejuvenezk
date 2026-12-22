{{-- Videos del doctor (galería tipo "video" del panel). Reproducción en resources/js/app.js; sin JS quedan los controles nativos. --}}
@if ($page['videos']->isNotEmpty())
    <section id="videos" class="pt-section" aria-labelledby="pt-videos-title">
        <div class="pt-head">
            <h2 id="pt-videos-title">{{ $page['texts']['videosTitle'] }}</h2>
            <p>{{ $page['texts']['videosLead'] }}</p>
        </div>
        <div class="pt-videos">
            @foreach ($page['videos']->take(3) as $video)
                <article class="pt-video" data-video-card>
                    @if ($video['is_iframe'])
                        <iframe src="{{ $video['url'] }}" title="{{ $video['title'] }}" loading="lazy"
                                referrerpolicy="strict-origin-when-cross-origin"
                                allow="accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                                allowfullscreen></iframe>
                    @else
                        <video controls preload="metadata" playsinline @if (! empty($video['poster'])) poster="{{ $video['poster'] }}" @endif>
                            <source src="{{ $video['url'] }}">
                        </video>
                        <button type="button" class="pt-video-play" aria-label="Reproducir video: {{ $video['title'] }}" hidden>
                            <i class="pt-ico" aria-hidden="true"><x-site-icon name="play" /></i>
                            <b>{{ $video['title'] }}</b>
                        </button>
                    @endif
                </article>
            @endforeach
        </div>
        @if ($page['videos']->count() > 3)
            <p class="pt-catalog"><a class="pt-more" href="{{ route('results') }}">Ver todos los videos</a></p>
        @endif
    </section>
@endif
