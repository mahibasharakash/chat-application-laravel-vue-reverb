<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script>
        window.__USER__ = {{ Illuminate\Support\Js::from(auth()->user()?->only(['id', 'name', 'email', 'about', 'phone', 'country', 'city', 'apartment', 'avatar_url'])) }};
    </script>
</head>
<body>
    <div id="app"></div>
</body>
</html>
