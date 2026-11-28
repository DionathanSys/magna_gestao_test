@props(['title', 'description' => null, 'icon' => null, 'href' => null, 'linkLabel' => 'Ver todos'])

<section {{ $attributes->class(['dc-card']) }}>
    <header class="dc-card-header">
        <div class="dc-heading">
            @if($icon)<span class="dc-heading-icon"><x-filament::icon :icon="$icon" /></span>@endif
            <div>
                <h2>{{ $title }}</h2>
                @if($description)<p>{{ $description }}</p>@endif
            </div>
        </div>
        @if($href)
            <a href="{{ $href }}" class="dc-text-link" aria-label="{{ $linkLabel }} — {{ $title }}">{{ $linkLabel }} <x-filament::icon icon="heroicon-m-arrow-up-right" /></a>
        @endif
        @isset($menu){{ $menu }}@endisset
    </header>
    <div class="dc-card-body">{{ $slot }}</div>
    @isset($footer)<footer class="dc-card-footer">{{ $footer }}</footer>@endisset
</section>
