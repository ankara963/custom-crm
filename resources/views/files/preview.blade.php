<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, noarchive">
    <title>Sample preview · Leviosa Boost</title>
    <style nonce="{{ $nonce }}">
        body { background:#f6f8f7; color:#162e28; margin:0; font:16px/1.55 system-ui,sans-serif; }
        main { max-width:38rem; padding:clamp(1rem,5vw,3rem); margin:3rem auto; overflow-wrap:anywhere; background:white; }
        header,footer { display:flex; flex-wrap:wrap; gap:1rem; justify-content:space-between; }
        header { font-size:.85rem; color:#10604c; border-bottom:2px solid; padding-bottom:1rem; }
        footer { border-top:1px solid #dfe6e3; padding-top:1rem; margin-top:2rem; }
        a { color:#10604c; font-weight:600; }
        h1 { font-size:clamp(1.5rem,6vw,2rem); line-height:1.2; letter-spacing:-.04em; }
        small { color:#576660; }
    </style>
</head>
<body>
<main>
    <header><strong>Leviosa Boost</strong><strong>SAMPLE ONLY</strong></header>
    <h1>{{ $name }}</h1>
    <small>{{ $contact }} · {{ $category }}</small>
    <p>{{ $description }}</p>
    <footer>
        <a href="{{ $back }}">Back to record</a>
        <a href="{{ $download }}">Download sample text</a>
    </footer>
</main>
<script nonce="{{ $nonce }}">
    // Hide a preview in the back/forward cache and recheck the current staff session on restore.
    window.addEventListener('pagehide', () => document.body.replaceChildren());
    window.addEventListener('pageshow', event => {
        if (event.persisted) location.reload();
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) document.body.hidden = true;
        else location.reload();
    });
</script>
</body>
</html>
