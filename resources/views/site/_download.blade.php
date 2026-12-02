@if ($url = config('etoile.site.app_store_url'))
    <a href="{{ $url }}" class="inline-flex items-center gap-2 rounded-full bg-white px-6 py-3 font-medium text-night transition hover:bg-lilac">
        <svg viewBox="0 0 24 24" class="size-5" fill="currentColor"><path d="M16.37 12.62c-.02-2.3 1.88-3.4 1.96-3.46-1.07-1.56-2.73-1.78-3.32-1.8-1.41-.14-2.76.83-3.47.83-.72 0-1.82-.81-2.99-.79-1.54.02-2.96.9-3.75 2.27-1.6 2.78-.41 6.89 1.15 9.14.76 1.1 1.67 2.34 2.86 2.3 1.15-.05 1.58-.74 2.97-.74 1.39 0 1.78.74 2.99.72 1.24-.02 2.02-1.12 2.77-2.23.87-1.28 1.23-2.52 1.25-2.58-.03-.01-2.4-.92-2.42-3.66ZM14.1 5.86c.63-.77 1.06-1.83.94-2.89-.91.04-2.02.61-2.67 1.37-.58.67-1.1 1.76-.96 2.8 1.02.08 2.05-.52 2.69-1.28Z"/></svg>
        Download on the App Store
    </a>
@else
    <span class="inline-flex items-center gap-2 rounded-full border border-white/20 px-6 py-3 text-white/80">Coming soon to the App Store</span>
@endif
