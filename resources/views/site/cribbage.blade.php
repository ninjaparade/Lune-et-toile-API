@extends('site.layout')

@section('content')
<section class="mx-auto grid max-w-6xl items-center gap-14 px-6 pt-10 pb-20 lg:grid-cols-2 lg:pt-20">
    <div>
        <p class="mb-5 text-sm font-medium tracking-widest text-lilac uppercase">Cribbage · Free · iPhone & iPad</p>
        <h1 class="font-display text-5xl leading-[1.05] font-semibold sm:text-6xl">Cribbage, <span class="text-lilac">one card at a time.</span></h1>
        <p class="mt-6 max-w-md text-lg leading-relaxed text-white/70">The pegging, the crib and the cut, played with friends at your own pace. Every hand is counted for you, with the fifteens, runs and nobs laid out so you can see where each point came from.</p>
        <div class="mt-9">@include('site._download', ['game' => 'cribbage'])</div>
    </div>
    <div class="relative mx-auto flex justify-center">
        <div class="absolute inset-0 -z-10 m-auto size-80 rounded-full bg-lilac/20 blur-3xl"></div>
        <img src="{{ asset('images/cribbage-pegging.webp') }}" alt="Pegging: you score fifteen and a run of three" class="w-64 rotate-[-4deg] rounded-[2.2rem] shadow-2xl ring-1 ring-white/10 sm:w-72">
        <img src="{{ asset('images/cribbage-last-hand.webp') }}" alt="" class="-ml-16 mt-16 hidden w-60 rotate-[5deg] rounded-[2.2rem] shadow-2xl ring-1 ring-white/10 sm:block">
    </div>
</section>

<section class="mx-auto max-w-6xl px-6 py-16">
    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ([
            ['☾', 'Play when it suits you', 'No clocks, no rush. Games wait for you, and a push tells you when it’s your turn.'],
            ['✦', 'Every hand counted', 'Hands and cribs are counted for you, with every fifteen, pair, run, flush and nob laid out.'],
            ['✎', 'Or count it yourself', 'Prefer the old way? Count by hand, with a hint when you’re stuck. Points you miss are lost.'],
            ['♠', 'Help with the discard', 'Not sure what to throw? Ask for a suggestion, weighed against every card that could be cut.'],
            ['◐', 'Short game or long', 'Play to 61 for a quick game, or 121 for a full trip around the board.'],
            ['✉', 'Friends, not strangers', 'The same account and friends as Lune et Étoile Chess. Free, no ads, no tracking.'],
        ] as [$icon, $heading, $body])
            <div class="rounded-3xl bg-dusk/80 p-7 ring-1 ring-white/5">
                <div class="mb-4 flex size-10 items-center justify-center rounded-full bg-lilac/15 text-lg text-lilac">{{ $icon }}</div>
                <h3 class="font-display text-xl">{{ $heading }}</h3>
                <p class="mt-2 leading-relaxed text-white/60">{{ $body }}</p>
            </div>
        @endforeach
    </div>
</section>

<section class="mx-auto max-w-6xl px-6 py-16">
    <div class="max-w-2xl">
        <p class="mb-3 text-sm font-medium tracking-widest text-lilac uppercase">Scoring</p>
        <h2 class="font-display text-4xl font-semibold">Every point, <span class="text-lilac">explained.</span></h2>
        <p class="mt-4 text-lg leading-relaxed text-white/60">Pegging points are called out as they happen, and every hand and crib is broken down at the count. New to cribbage or rusty on runs, you’ll always see what scored and why.</p>
    </div>
    <div class="mt-12 grid grid-cols-2 gap-6 lg:grid-cols-4">
        @foreach ([
            'pegging' => ['Pegging', 'Fifteen for 2 and a run of 3 for 3, called out as you play.'],
            'last-hand' => ['The count', 'Each hand and crib, with every fifteen, pair and run listed.'],
            'count-hint' => ['Count it yourself', 'Counting by hand? A hint shows what your cards are worth.'],
            'gameover' => ['Head to head', 'Your record against each friend, game after game.'],
        ] as $file => [$heading, $body])
            <figure>
                <img src="{{ asset("images/cribbage-$file.webp") }}" alt="{{ $heading }}" loading="lazy" class="rounded-[2rem] ring-1 ring-white/10">
                <figcaption class="mt-4">
                    <h3 class="font-display text-lg">{{ $heading }}</h3>
                    <p class="mt-1 text-sm leading-relaxed text-white/60">{{ $body }}</p>
                </figcaption>
            </figure>
        @endforeach
    </div>
</section>

<section class="mx-auto max-w-6xl px-6 py-16">
    <div class="grid items-center gap-12 rounded-[2.5rem] bg-dusk/80 p-8 ring-1 ring-white/5 sm:p-12 lg:grid-cols-[1fr_auto_auto]">
        <div class="max-w-md">
            <p class="mb-3 text-sm font-medium tracking-widest text-lilac uppercase">Discard help</p>
            <h2 class="font-display text-4xl font-semibold">Stuck on the discard?</h2>
            <p class="mt-4 text-lg leading-relaxed text-white/60">Ask for a suggestion and every way to split your six cards is weighed against every possible cut. You see what the best keep is worth in your hand and the crib, and the next best choice too. Take it, or trust your gut.</p>
        </div>
        <img src="{{ asset('images/cribbage-discard.webp') }}" alt="Six cards, with Suggest a discard" loading="lazy" class="w-52 rounded-[2rem] ring-1 ring-white/10">
        <img src="{{ asset('images/cribbage-discard-advice.webp') }}" alt="The suggested discard, with what it’s worth" loading="lazy" class="hidden w-52 rounded-[2rem] ring-1 ring-white/10 sm:block">
    </div>
</section>

<section class="py-16">
    <div class="mx-auto flex max-w-6xl snap-x gap-6 overflow-x-auto px-6 pb-4">
        @foreach (['home' => 'All your games at a glance', 'count' => 'Count your hand and crib', 'chat' => 'Chat, if you both want to'] as $file => $caption)
            <figure class="w-60 shrink-0 snap-start">
                <img src="{{ asset("images/cribbage-$file.webp") }}" alt="{{ $caption }}" loading="lazy" class="rounded-[2rem] ring-1 ring-white/10">
                <figcaption class="mt-3 text-center text-sm text-white/60">{{ $caption }}</figcaption>
            </figure>
        @endforeach
    </div>
</section>

<section class="mx-auto max-w-3xl px-6 py-16 text-center">
    <h2 class="font-display text-4xl font-semibold">Fifteen-two, fifteen-four.</h2>
    <p class="mt-4 text-lg text-white/60">Invite a friend and deal the first hand tonight. Peg out next week.</p>
    <div class="mt-8">@include('site._download', ['game' => 'cribbage'])</div>
</section>
@endsection
