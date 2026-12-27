<!DOCTYPE html>
<html lang="en" class="h-full bg-[#0f0f2a]">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Admin · Lune et Étoile</title>
    <link rel="icon" href="/apple-touch-icon.png">
    @viteReactRefresh
    @vite(['resources/css/admin.css', 'resources/js/admin.tsx'])
    <x-inertia::head />
</head>
<body class="h-full font-sans text-white antialiased">
    <x-inertia::app />
</body>
</html>
