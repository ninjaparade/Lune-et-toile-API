@extends('site.layout')

@section('content')
<section class="mx-auto grid max-w-6xl items-center gap-14 px-6 pt-10 pb-10 lg:grid-cols-[1fr_1.1fr] lg:pt-16">
    <div>
        <span class="rounded-full bg-lilac/15 px-3 py-1 text-xs font-semibold tracking-widest text-lilac uppercase">{{ config('etoile.site.cribbage_app_store_url') ? 'Out now' : 'Coming soon' }} · iPhone & iPad</span>
        <h1 class="mt-6 font-display text-5xl leading-[1.05] font-semibold sm:text-6xl">Cribbage, <span class="text-lilac">one card at a time.</span></h1>
        <p class="mt-6 max-w-md text-lg leading-relaxed text-white/70">The pegging, the crib and the cut, played with friends at your own pace. Every hand is counted for you, with the fifteens, runs and nobs laid out so you can see where each point came from.</p>
        <ul class="mt-8 space-y-2 text-white/70">
            <li>· Games to 61 or 121 points</li>
            <li>· Same account and friends as Lune et Étoile Chess</li>
            <li>· Free, no ads, no strangers</li>
        </ul>
        <div class="mt-9">@include('site._download', ['game' => 'cribbage'])</div>
    </div>
    <div class="relative flex justify-center">
        <div class="absolute inset-0 -z-10 m-auto size-80 rounded-full bg-lilac/20 blur-3xl"></div>
        <img src="{{ asset('images/cribbage-pegging-v1.webp') }}" alt="Pegging: the running count and your hand" class="w-60 rotate-[-6deg] rounded-[2.2rem] shadow-2xl ring-4 ring-[#262a57] sm:w-72">
        <img src="{{ asset('images/cribbage-count-v1.webp') }}" alt="The count: each point in your hand explained" class="-ml-20 mt-20 hidden w-64 rotate-[5deg] rounded-[2.2rem] shadow-2xl ring-4 ring-[#262a57] sm:block sm:w-72">
    </div>
</section>
@endsection
