@extends('site.legal')
@php($mail = config('etoile.site.support_email'))

@section('legal')
<p class="mt-6">Need a hand? Email <a href="mailto:{{ $mail }}">{{ $mail }}</a> and we’ll get back to you, usually within a couple of days.</p>

<h2>How do I add a friend?</h2>
<p>Tap the friends icon on the Games screen and enter their username or UID. Your own UID is on the same screen with a Copy button. If they aren’t on the app yet, enter their email and we’ll send an invite.</p>

<h2>Why can’t I make a move?</h2>
<p>If a move would leave your king in check, the board highlights the attacking piece and shows why. The same goes for castling: you’ll see which rule is stopping it.</p>

<h2>What’s the undo window?</h2>
<p>In settings you can choose a few seconds to take a move back before it’s sent to your opponent. It’s off by default.</p>

<h2>I’m not getting notifications</h2>
<p>Check Settings › Notifications › Lune et Étoile on your device and make sure notifications are allowed.</p>

<h2>Delete my account</h2>
<p>Email <a href="mailto:{{ $mail }}">{{ $mail }}</a> from your account’s email address and we’ll delete your account and data within 30 days.</p>

<h2>Report a player</h2>
<p>Email us with their username and what happened. We take abuse seriously.</p>
@endsection
