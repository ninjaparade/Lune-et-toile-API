<!DOCTYPE html>
<html lang="en" class="bg-night">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' · ' : '' }}Lune et Étoile — old games, played slowly, with friends</title>
    <meta name="description" content="Lune et Étoile is a small house of turn-based games for iPhone and iPad: chess now, cribbage soon. Play friends at your own pace. Free, no ads, no tracking.">
    <meta property="og:title" content="Lune et Étoile">
    <meta property="og:description" content="Old games, played slowly, with people you like.">
    <meta property="og:image" content="{{ asset('images/01-play-with-friends-v2.webp') }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=fraunces:500,600|inter:400,500,600" rel="stylesheet">
    @vite('resources/css/site.css')
</head>
<body class="stars min-h-screen bg-night font-sans text-white antialiased">
    <header class="mx-auto flex max-w-6xl items-center justify-between px-6 py-6">
        <a href="{{ route('home') }}" class="flex items-center gap-3">
            <img src="{{ asset('images/app-icon.png') }}" alt="" class="size-9 rounded-[10px]">
            <span class="font-display text-lg">Lune et Étoile</span>
        </a>
        <nav class="flex gap-6 text-sm text-white/60">
            @foreach (['chess' => 'Chess', 'cribbage' => 'Cribbage', 'support' => 'Support'] as $name => $label)
                <a href="{{ route($name) }}" @class(['hover:text-white', 'text-white' => request()->routeIs($name)])>{{ $label }}</a>
            @endforeach
        </nav>
    </header>

    <main>{{ $slot ?? '' }}@yield('content')</main>

    <footer class="mx-auto mt-24 max-w-6xl border-t border-white/10 px-6 py-10 text-sm text-white/50">
        <div class="flex flex-col justify-between gap-4 sm:flex-row">
            <p>© {{ date('Y') }} {{ config('etoile.site.operator') }}. Made with care in Canada.</p>
            <div class="flex gap-6">
                <a href="{{ route('privacy') }}" class="hover:text-white">Privacy</a>
                <a href="{{ route('terms') }}" class="hover:text-white">Terms</a>
                <a href="{{ route('support') }}" class="hover:text-white">Support</a>
            </div>
        </div>
    </footer>
</body>
</html>
