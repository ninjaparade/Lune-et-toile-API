@extends('site.layout')

@section('content')
<section class="mx-auto grid max-w-6xl items-center gap-14 px-6 pt-10 pb-20 lg:grid-cols-2 lg:pt-20">
    <div>
        <p class="mb-5 text-sm font-medium tracking-widest text-lilac uppercase">Free · No ads · iPhone & iPad</p>
        <h1 class="font-display text-5xl leading-[1.05] font-semibold sm:text-6xl">Chess with friends,<br><span class="text-lilac">at your own pace.</span></h1>
        <p class="mt-6 max-w-md text-lg leading-relaxed text-white/70">Make a move over coffee. Get a nudge when it's your turn. Lune et Étoile is a calm, unhurried way to keep a game going with the people you like.</p>
        <div class="mt-9">@include('site._download')</div>
    </div>
    <div class="relative mx-auto flex justify-center">
        <div class="absolute inset-0 -z-10 m-auto size-80 rounded-full bg-lilac/20 blur-3xl"></div>
        <img src="{{ asset('images/01-play-with-friends-v2.webp') }}" alt="A game in progress with chat" class="w-64 rotate-[-4deg] rounded-[2.2rem] shadow-2xl ring-1 ring-white/10 sm:w-72">
        <img src="{{ asset('images/07-light-mode-v2.webp') }}" alt="" class="-ml-16 mt-16 hidden w-60 rotate-[5deg] rounded-[2.2rem] shadow-2xl ring-1 ring-white/10 sm:block">
    </div>
</section>

<section class="mx-auto max-w-6xl px-6 py-16">
    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ([
            ['☾', 'Play when it suits you', 'No clocks, no rush. Games wait for you, and a push tells you when your friend has moved.'],
            ['↺', 'A moment to reconsider', 'Turn on a short undo window and take back a slip before it’s sent.'],
            ['✦', 'Learn as you play', 'Can’t make a move? The board shows exactly which piece is in the way, and why.'],
            ['✉', 'Friends, not strangers', 'You only ever play people you’ve added. No random matchmaking, no strangers.'],
            ['♞', 'Beautiful piece sets', 'Pick from hand-drawn sets, in light or dark, on iPhone and iPad.'],
            ['◎', 'Nothing to sell you', 'Free, no ads, no tracking. Add friends by username or a shareable ID.'],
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
        <p class="mb-3 text-sm font-medium tracking-widest text-lilac uppercase">Learn as you play</p>
        <h2 class="font-display text-4xl font-semibold">It tells you <span class="text-lilac">why.</span></h2>
        <p class="mt-4 text-lg leading-relaxed text-white/60">Tap a move that isn’t allowed and the board shows you the reason: the piece pinning yours, the square under attack, the pieces in the way. No more guessing what you missed.</p>
    </div>
    <div class="mt-12 grid grid-cols-2 gap-6 lg:grid-cols-4">
        @foreach ([
            '03-explains-moves' => ['Still in check', 'The attacker and its path to your king, highlighted.'],
            '08-pinned-piece' => ['Pinned pieces', 'Your knight can’t move — that bishop is why.'],
            '09-castle-through-check' => ['Castling through check', 'See exactly which square is attacked, and by what.'],
            '10-castle-blocked' => ['Pieces in the way', 'The pieces stopping you from castling, marked.'],
        ] as $file => [$heading, $body])
            <figure>
                <img src="{{ asset("images/$file-v2.webp") }}" alt="{{ $heading }}" loading="lazy" class="rounded-[2rem] ring-1 ring-white/10">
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
            <p class="mb-3 text-sm font-medium tracking-widest text-lilac uppercase">Undo window</p>
            <h2 class="font-display text-4xl font-semibold">Changed your mind?</h2>
            <p class="mt-4 text-lg leading-relaxed text-white/60">Turn on a short undo window and every move waits a few seconds before it’s sent. Take it back, or send it straight away. Your setting follows you to every device.</p>
        </div>
        <img src="{{ asset('images/11-undo-just-played-v2.webp') }}" alt="A move waiting with Undo and Send buttons" loading="lazy" class="w-52 rounded-[2rem] ring-1 ring-white/10">
        <img src="{{ asset('images/02-undo-window-v2.webp') }}" alt="The undo countdown running down" loading="lazy" class="hidden w-52 rounded-[2rem] ring-1 ring-white/10 sm:block">
    </div>
</section>

<section class="py-16">
    <div class="mx-auto flex max-w-6xl snap-x gap-6 overflow-x-auto px-6 pb-4">
        @foreach (['01-play-with-friends' => 'Play at your own pace', '07-light-mode' => 'Light or dark', '04-games-list' => 'All your games at a glance', '05-friends' => 'Add friends by username or UID'] as $file => $caption)
            <figure class="w-60 shrink-0 snap-start">
                <img src="{{ asset("images/$file-v2.webp") }}" alt="{{ $caption }}" loading="lazy" class="rounded-[2rem] ring-1 ring-white/10">
                <figcaption class="mt-3 text-center text-sm text-white/60">{{ $caption }}</figcaption>
            </figure>
        @endforeach
    </div>
</section>

<section class="mx-auto max-w-3xl px-6 py-16 text-center">
    <h2 class="font-display text-4xl font-semibold">Your move.</h2>
    <p class="mt-4 text-lg text-white/60">Invite a friend and start a game tonight. Finish it next week.</p>
    <div class="mt-8">@include('site._download')</div>
</section>
@endsection
