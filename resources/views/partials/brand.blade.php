@inject('branding', 'App\Support\Branding')
<div class="brand">
    @if ($branding->hasLogo())
        <img class="brand-logo" src="{{ $branding->logoUrl() }}" alt="">
    @endif
    <div class="brand-text">
        <span class="brand-title">{{ $branding->title() }}</span>
        @if ($branding->tagline())
            <span class="brand-tagline">{{ $branding->tagline() }}</span>
        @endif
    </div>
</div>
