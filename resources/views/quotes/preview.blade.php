<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Leviosa · Sample quote {{ $version }}</title>
    <link rel="icon" type="image/svg+xml" href="/leviosa.svg?v=2">
    <style>
        @page { margin: 16mm; }
        body { font: 15px/1.55 system-ui, sans-serif; background:#f6f8fb; color:#34495e; margin:0; }
        main { max-width:44rem; margin:2rem auto; padding:clamp(1rem,5vw,3rem); background:white; overflow-wrap:anywhere; }
        header, .price { display:flex; align-items:center; flex-wrap:wrap; gap:1rem; justify-content:space-between; }
        header { border-bottom:2px solid #3b8fc8; padding-bottom:1rem; font-weight:600; }
        header img { max-width:100%; height:auto; }
        h1 { font-size:2rem; letter-spacing:-.04em; margin-bottom:0; }
        h2 { margin:1.5rem 0 .25rem; font-size:1rem; }
        p { margin:.25rem 0; }
        .price { border-top:1px solid #dce5ee; margin-top:1.5rem; padding-top:1rem; break-inside:avoid; }
        .price strong { font-size:1.6rem; }
        table { border-collapse:collapse; width:100%; table-layout:fixed; font-variant-numeric:tabular-nums; }
        th,td { text-align:left; padding:.7rem .2rem; border-bottom:1px solid #dce5ee; }
        td:last-child,th:last-child { text-align:right; }
        tr { break-inside:avoid; }
        h1,h2,thead,.price { break-after:avoid; }
        footer { color:#5c6d7e; margin-top:2rem; font-size:.875rem; }
        @media print {
            body,main { background:white; padding:0; margin:0; max-width:none; }
            thead { display:table-header-group; }
        }
    </style>
</head>
<body>
<main>
    <header>
        <img src="/leviosa-boost.png" alt="Leviosa Boost" width="204" height="34">
        <span>Sample quote · Version {{ $version }}</span>
    </header>
    <h1>{{ $service }}</h1>
    <p>{{ $status }} · {{ $date }}</p>
    <h2>Prepared for</h2>
    <p>{{ $customer->name }}</p>
    @if ($customer->email)<p>{{ $customer->email }}</p>@endif
    @if ($customer->phone)<p>{{ $customer->phone }}</p>@endif
    <div class="price">
        <span>{{ $type }} · USD</span>
        <strong>{{ $total }}</strong>
    </div>
    <table>
        <thead>
        <tr><th scope="col">Payment</th><th scope="col">Due date</th><th scope="col">Amount</th></tr>
        </thead>
        <tbody>
        @foreach ($rows as $row)
            <tr><td>{{ $row['label'] }}</td><td>{{ $row['due'] }}</td><td>{{ $row['amount'] }}</td></tr>
        @endforeach
        </tbody>
    </table>
    <footer>Fictional sample for demonstration only. This schedule describes proposed terms. No payment is due.</footer>
</main>
</body>
</html>
