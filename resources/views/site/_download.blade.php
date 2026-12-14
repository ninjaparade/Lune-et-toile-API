{{-- Apple's official badge, unmodified (developer.apple.com/app-store/marketing/guidelines). Keep it at least 40px tall. --}}
@if ($url = config('etoile.site.app_store_url'))
    <a href="{{ $url }}" class="inline-block">
        <img src="{{ asset('images/app-store-badge.svg') }}" alt="Download on the App Store" class="h-14 w-auto">
    </a>
@else
    <span class="inline-flex items-center gap-2 rounded-full border border-white/20 px-6 py-3 text-white/80">Coming soon to the App Store</span>
@endif
