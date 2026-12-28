<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>@yield('title')</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet"><link href="/css/app.css" rel="stylesheet">
</head>
<body>
<main class="guest"><div class="guest-card"><div class="panel text-center">
    <div class="muted num">Error @yield('code')</div>
    <h1>@yield('message')</h1>
    <a class="btn btn-primary mt-3" href="/">Back to the dashboard</a>
</div></div></main>
</body>
</html>
