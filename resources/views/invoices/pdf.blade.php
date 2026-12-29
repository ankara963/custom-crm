<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline'">
    <title>Sample invoice {{ $invoice['number'] }}</title>
    <style>
        * { box-sizing:border-box; }
        body { margin:0; color:#142f2a; font:10pt/1.45 Arial, sans-serif; font-variant-numeric:tabular-nums; }
        header { display:flex; justify-content:space-between; align-items:flex-end; border-top:3px solid #10604c; padding-top:16px; }
        h1 { font-size:21pt; margin:0; letter-spacing:-.04em; }
        h2 { font-size:13pt; margin:18pt 0 7pt; break-after:avoid; }
        p { margin:0; color:#485d57; }
        dl { display:grid; grid-template-columns:1fr 1.4fr; gap:14px; padding:16px 0; margin:0; }
        dt { color:#415850; font-size:9pt; }
        dd { font-weight:bold; margin:3px 0 0; overflow-wrap:anywhere; }
        .summary { grid-template-columns:repeat(4,minmax(0,1fr)); background:#ebf6f2; padding:14px; break-inside:avoid; }
        .summary dd { font-size:10.5pt; white-space:nowrap; }
        table { border-collapse:collapse; width:100%; table-layout:fixed; font-size:9pt; }
        th,td { text-align:right; padding:9px 4px; border-bottom:1px solid #d8e6df; white-space:nowrap; }
        :is(th,td):nth-child(-n+2) { text-align:left; }
        thead { display:table-header-group; }
        thead th { background:#f1f5f4; }
        tbody th { font-weight:normal; }
        tr { break-inside:avoid; }
    </style>
</head>
<body>
<main>
    <header>
        <h1>Invoice {{ $invoice['number'] }}</h1>
        <p>Issued {{ $invoice['issued_on'] }} · USD</p>
    </header>
    <dl>
        <div><dt>Customer</dt><dd>{{ $invoice['customer_name'] }}</dd></div>
        <div><dt>Service</dt><dd>{{ $invoice['service_name'] }}</dd></div>
    </dl>
    <p>As of {{ $asOf }} · {{ $invoice['status'] }}</p>
    @if ($invoice['allocation_review'])
        <p>Payment splits need review. Verify the schedule before using this statement for collections.</p>
    @endif
    <dl class="summary">
        @foreach (['total'=>'Total','paid'=>'Paid','balance'=>'Balance','overdue'=>'Overdue'] as $key=>$label)
            <div><dt>{{ $label }}</dt><dd>{{ \App\Support\QuoteTerms::dollars($invoice[$key.'_cents']) }}</dd></div>
        @endforeach
    </dl>
    <h2>Payment schedule</h2>
    <table>
        <thead>
            <tr>
                <th scope="col">Payment</th>
                <th scope="col">Due date</th>
                <th scope="col">Scheduled</th>
                <th scope="col">Paid</th>
                <th scope="col">Remaining</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice['dues'] as $row)
                <tr>
                    <th scope="row">{{ $row['position'] }} · {{ match($row['kind']) {'deposit'=>'Deposit', 'full'=>'Pay in full', default=>'Installment'} }}</th>
                    <td>{{ $row['due_date'] }}</td>
                    <td>{{ \App\Support\QuoteTerms::dollars($row['amount_cents']) }}</td>
                    <td>{{ \App\Support\QuoteTerms::dollars($row['paid_cents']) }}</td>
                    <td>{{ \App\Support\QuoteTerms::dollars($row['balance_cents']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</main>
</body>
</html>
