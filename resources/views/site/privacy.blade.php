@extends('site.legal')
@php($op = config('etoile.site.operator'))
@php($mail = config('etoile.site.support_email'))

@section('legal')
<p class="mt-6">Lune et Étoile (“the app”) is made by {{ $op }}. This policy explains what we collect, why, and what you can do about it. The short version: we collect only what the app needs to let you play chess with friends. <strong>We show no ads, use no analytics or tracking SDKs, and never sell your data.</strong></p>

<h2>What we collect</h2>
<ul>
    <li><strong>Account details</strong> — your name, username, email address and a securely hashed password.</li>
    <li><strong>Games</strong> — the moves, results and timestamps of games you play, and who you played.</li>
    <li><strong>Chat messages</strong> you send inside a game, if chat is turned on for your account (it’s off by default). Both players can see them.</li>
    <li><strong>Friends and invitations</strong> — who you’ve added, and email addresses you enter to invite someone.</li>
    <li><strong>Reports and blocks</strong> — players you block, and reports you make (including the recent messages of the game being reported), so we can act on them.</li>
    <li><strong>Preferences</strong> — settings such as your piece set and undo window, so they follow you between devices.</li>
    <li><strong>Device push token</strong>, if you allow notifications, so we can tell you when it’s your turn.</li>
    <li><strong>Basic server logs</strong> (such as IP address and request time), kept briefly for security and troubleshooting.</li>
</ul>

<h2>How we use it</h2>
<p>Only to run the app: signing you in, syncing games between players, delivering notifications and invitations, and keeping the service secure. We do not use your data for advertising or profiling.</p>

<h2>Who we share it with</h2>
<p>We use a small number of service providers who process data on our behalf, only as needed to provide the app:</p>
<ul>
    <li><strong>Apple Push Notification service</strong> — to deliver turn notifications. Notifications are generic and don’t contain your moves or messages.</li>
    <li><strong>Pusher</strong> — to deliver moves and messages in real time.</li>
    <li><strong>Our hosting and email providers</strong> — to store the service’s data and send account and invitation emails.</li>
</ul>
<p>Other players can see your name, username, games with them, and messages you send them. We may disclose information if required by law.</p>

<h2>Retention and deletion</h2>
<p>We keep your data while your account exists. You can ask us to delete your account and its data at any time by emailing <a href="mailto:{{ $mail }}">{{ $mail }}</a> from your account’s address; we’ll do so within 30 days. Games you played may remain visible to your opponent without your personal details.</p>

<h2>Your rights</h2>
<p>Depending on where you live (including under Canada’s PIPEDA, the GDPR and California law), you may have the right to access, correct, export or delete your information. Contact us and we’ll help.</p>

<h2>Children</h2>
<p>The app isn’t directed to children under 13, and we don’t knowingly collect their information. If you believe a child has created an account, contact us and we’ll remove it.</p>

<h2>Changes</h2>
<p>If we change this policy — for example if we introduce advertising or purchases in a future version — we’ll update this page and the date above before that change takes effect, and tell you in the app where appropriate.</p>

<h2>Contact</h2>
<p>{{ $op }} · <a href="mailto:{{ $mail }}">{{ $mail }}</a></p>
@endsection
