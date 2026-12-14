<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | Afree-ERP</title>
    <style>
        body{margin:0;background:#f2f6f8;color:#153044;font:1rem/1.5 system-ui,sans-serif}
        main{max-width:34rem;margin:12vh auto;padding:2rem;background:#fff;border:1px solid #d6e2e9;border-radius:1rem}
        h1{line-height:1.2;margin:.4rem 0 1rem} a{display:inline-block;color:#135a76;font-weight:650;margin-top:1rem}
        a:focus-visible{outline:3px solid #117574;outline-offset:4px}
        @media(max-width:42rem){main{margin:7vh 1rem;padding:1.4rem}}
    </style>
</head>
<body>
    <main aria-labelledby="error-title">
        <span>Afree-ERP · @yield('code')</span>
        <h1 id="error-title">@yield('title')</h1>
        <p>@yield('help')</p>
        <a href="{{ url('/accueil') }}">Retour à l’accueil</a>
    </main>
</body>
</html>
