@extends('site.layout')

@section('content')
<section class="mx-auto max-w-6xl px-6 pt-12 pb-14 lg:pt-20">
    <p class="mb-5 text-sm font-medium tracking-widest text-lilac uppercase">Games for friends · Free · No ads</p>
    <h1 class="font-display text-5xl leading-[1.05] font-semibold sm:text-7xl">Old games, played slowly,<br><span class="text-lilac">with people you like.</span></h1>
    <p class="mt-6 max-w-xl text-lg leading-relaxed text-white/70">Lune et Étoile is a small house of turn-based games. Make a move when it suits you, get a gentle nudge when it's your turn, and keep a game going for days.</p>
</section>

<section class="mx-auto grid max-w-6xl gap-5 px-6 lg:grid-cols-[1.6fr_1fr]">
    <div class="relative overflow-hidden rounded-[2.5rem] bg-gradient-to-br from-[#1d2050] to-dusk p-8 ring-1 ring-white/5 sm:p-12">
        <div class="relative z-10 flex h-full max-w-xs flex-col sm:max-w-[15rem] lg:max-w-[17rem]">
            <p class="text-xs font-semibold tracking-widest text-[#f2c46d] uppercase">Featured · Out now</p>
            <h2 class="mt-4 font-display text-5xl font-semibold">Chess</h2>
            <p class="mt-4 leading-relaxed text-white/70">Correspondence chess with friends. No clocks, an undo window for slips, and a board that shows you why a move isn't allowed.</p>
            <div class="mt-10 flex flex-wrap items-center gap-6 lg:mt-auto lg:pt-24">
                @include('site._download')
                <a href="{{ route('chess') }}" class="text-sm text-lilac hover:text-white">Learn more →</a>
            </div>
        </div>
        <div class="pointer-events-none absolute top-10 -right-4 hidden sm:block lg:-right-2">
            <img src="{{ asset('images/01-play-with-friends-v2.webp') }}" alt="" class="w-44 rotate-[-4deg] rounded-[1.8rem] shadow-2xl ring-1 ring-white/10 lg:w-48">
            <img src="{{ asset('images/03-explains-moves-v2.webp') }}" alt="" class="-mt-60 ml-24 w-44 rotate-[5deg] rounded-[1.8rem] shadow-2xl ring-1 ring-white/10 lg:w-48">
        </div>
    </div>

    <div class="flex flex-col rounded-[2.5rem] bg-dusk/70 p-8 ring-1 ring-white/5 sm:p-10">
        <span class="self-start rounded-full bg-lilac/15 px-3 py-1 text-xs font-semibold tracking-widest text-lilac uppercase">{{ config('etoile.site.cribbage_app_store_url') ? 'Out now' : 'Coming soon' }}</span>
        <div class="relative mx-auto my-8 h-48 w-56">
            <img src="{{ asset('images/card-5h.webp') }}" alt="" class="absolute top-4 left-0 w-28 -rotate-12 drop-shadow-2xl">
            <img src="{{ asset('images/card-qh.webp') }}" alt="" class="absolute top-0 left-14 w-28 -rotate-2 drop-shadow-2xl">
            <img src="{{ asset('images/card-kc.webp') }}" alt="" class="absolute top-6 left-28 w-28 rotate-10 drop-shadow-2xl">
        </div>
        <h2 class="font-display text-4xl font-semibold">Cribbage</h2>
        <p class="mt-3 leading-relaxed text-white/70">Fifteen-two, fifteen-four. Pegging, the crib and every hand counted for you, at your own pace.</p>
        <div class="mt-6 flex flex-wrap items-center gap-6">
            @if (config('etoile.site.cribbage_app_store_url'))
                @include('site._download', ['game' => 'cribbage'])
            @endif
            <a href="{{ route('cribbage') }}" class="text-sm text-lilac hover:text-white">Take a look →</a>
        </div>
    </div>
</section>

<section class="mt-24 border-t border-white/10">
    <div class="mx-auto grid max-w-6xl gap-10 px-6 pt-16 sm:grid-cols-3">
        @foreach ([
            ['One account, every game', 'Your friends and your username come with you from chess to cribbage.'],
            ['Friends, not strangers', 'You only play people you’ve added. No matchmaking, no leaderboards.'],
            ['Nothing to sell you', 'Free, no ads, no tracking. Just the game and the people you play with.'],
        ] as [$heading, $body])
            <div>
                <h3 class="font-display text-xl">{{ $heading }}</h3>
                <p class="mt-2 leading-relaxed text-white/60">{{ $body }}</p>
            </div>
        @endforeach
    </div>
</section>
@endsection
