<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Báo cáo tổng hợp dashboard – Learnova</title>
    <style>
        @page { size: A4 portrait; margin: 18mm; }
        * { box-sizing: border-box; }
        body { margin: 2rem auto; max-width: 48rem; padding: 0 1rem; color: #172b38; font: 1rem/1.5 Arial, sans-serif; }
        header { border-bottom: 2px solid #264659; }
        h1 { margin: .25rem 0 1rem; font-size: 1.7rem; }
        dl { display: grid; grid-template-columns: max-content 1fr; gap: .25rem 1rem; }
        dd { margin: 0; overflow-wrap: anywhere; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border-bottom: 1px solid #ccd5da; padding: .45rem; text-align: left; }
        thead th { border-bottom: 2px solid #264659; }
        tbody th { font-weight: normal; }
        td:nth-child(2), th:nth-child(2) { text-align: right; font-variant-numeric: tabular-nums; }
        button { margin-top: 1.25rem; padding: .55rem 1rem; cursor: pointer; }
        @media print { body { margin: 0; max-width: none; padding: 0; } button { display: none; } tr { break-inside: avoid; } }
    </style>
</head>
<body>
    <header><strong>Learnova</strong><h1>Báo cáo tổng hợp dashboard</h1></header>
    <dl>
        @foreach ($metadata as $label => $value)
            <dt>{{ $label }}</dt><dd>{{ $value }}</dd>
        @endforeach
    </dl>
    <table>
        <thead><tr><th scope="col">Chỉ số</th><th scope="col">Giá trị</th><th scope="col">Đơn vị</th></tr></thead>
        <tbody>
            @foreach ($rows as [$label, $value, $unit])
                <tr>
                    <th scope="row">{{ $label }}</th>
                    <td>{{ number_format($value, $unit === 'sao' ? 1 : 0, ',', '.') }}</td>
                    <td>{{ $unit }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <button type="button" onclick="window.print()">In / Lưu PDF</button>
    <script>window.addEventListener('load', () => window.print());</script>
</body>
</html>
