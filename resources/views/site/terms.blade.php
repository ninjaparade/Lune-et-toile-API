@extends('site.legal')
@php($op = config('etoile.site.operator'))
@php($mail = config('etoile.site.support_email'))

@section('legal')
<p class="mt-6">These terms apply to your use of Lune et Étoile (“the app”), provided by {{ $op }}. By creating an account you agree to them. Apple’s <a href="https://www.apple.com/legal/internet-services/itunes/dev/stdeula/">Standard End User License Agreement</a> also applies.</p>

<h2>Your account</h2>
<p>You must be at least 13 to use the app. Keep your password safe; you’re responsible for activity on your account. Choose a username that isn’t offensive or impersonating someone.</p>

<h2>Playing fair and being kind</h2>
<ul>
    <li>Don’t harass, threaten or abuse other players, including in chat.</li>
    <li>Don’t send spam, illegal content, or anything sexual or hateful.</li>
    <li>Don’t attempt to disrupt, overload or gain unauthorised access to the service.</li>
</ul>
<p>We may remove content or suspend accounts that break these rules. To report a player or message, email <a href="mailto:{{ $mail }}">{{ $mail }}</a>.</p>

<h2>Your content</h2>
<p>You own the messages you write. You give us permission to store and deliver them to the players you send them to, as needed to run the app.</p>

<h2>Price</h2>
<p>The app is currently free and contains no ads or purchases. If that changes, we’ll update these terms first.</p>

<h2>The service</h2>
<p>We work hard to keep the app running, but it’s provided “as is”, without warranties, and may occasionally be unavailable or change. To the extent permitted by law, {{ $op }} isn’t liable for indirect or consequential losses arising from your use of the app.</p>

<h2>Ending</h2>
<p>You can stop using the app and ask us to delete your account at any time. We may end accounts that break these terms.</p>

<h2>Law and changes</h2>
<p>These terms are governed by the laws of Ontario, Canada. We may update them; continued use after an update means you accept the new terms.</p>

<h2>Contact</h2>
<p><a href="mailto:{{ $mail }}">{{ $mail }}</a></p>
@endsection
