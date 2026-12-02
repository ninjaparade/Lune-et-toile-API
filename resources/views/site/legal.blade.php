@extends('site.layout')

@section('content')
<article class="prose-legal mx-auto max-w-2xl px-6 pt-8">
    <h1 class="font-display text-4xl font-semibold text-white">{{ $title }}</h1>
    <p class="mt-2 text-sm text-white/50">Last updated {{ config('etoile.site.legal_updated') }}</p>
    @yield('legal')
</article>
@endsection
