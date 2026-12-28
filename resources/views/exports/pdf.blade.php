<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ $title }}</title>
    <style>
        @page {
            margin: 20px 25px 45px 25px;
        }

        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            font-size: 9px;
            color: #1a1a1a;
            margin: 0;
            padding: 0;
        }

        /* Header */
        .report-header {
            text-align: center;
            margin-bottom: 8px;
            padding-bottom: 6px;
            border-bottom: 1.5px solid #2d2d2d;
        }

        .report-header h1 {
            font-size: 14px;
            font-weight: 700;
            margin: 0 0 3px 0;
            color: #2d2d2d;
            letter-spacing: 0.3px;
        }

        .report-header .report-meta {
            font-size: 8px;
            color: #666;
        }

        /* Table */
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
        }

        thead tr {
            background-color: #2d2d2d;
        }

        thead th {
            color: #ffffff;
            font-weight: 600;
            font-size: 8px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            padding: 5px 6px;
            text-align: left;
            border: none;
        }

        tbody tr {
            border-bottom: 1px solid #e5e5e5;
        }

        tbody tr:nth-child(even) {
            background-color: #f8f8f8;
        }

        tbody td {
            padding: 4px 6px;
            font-size: 8px;
            color: #333;
            vertical-align: top;
        }

        /* Footer */
        .footer {
            position: fixed;
            bottom: -35px;
            left: 0;
            right: 0;
            height: 30px;
            text-align: center;
            border-top: 1px solid #e0e0e0;
            padding-top: 5px;
        }

        .footer img {
            height: 16px;
            opacity: 0.6;
        }

        .footer .page-number {
            font-size: 7px;
            color: #999;
            margin-top: 2px;
        }
    </style>
</head>
<body>
    {{-- Header --}}
    <div class="report-header">
        <h1>{{ $title }}</h1>
        <div class="report-meta">
            {{ __('said-reports::engine.generated_on') }}: {{ now()->format('d/m/Y H:i') }}
        </div>
    </div>

    {{-- Data Table --}}
    <table>
        @if(!empty($headings))
            <thead>
                <tr>
                    @foreach($headings as $heading)
                        <th>{{ $heading }}</th>
                    @endforeach
                </tr>
            </thead>
        @endif
        <tbody>
            @forelse($data as $row)
                <tr>
                    @foreach($row as $cell)
                        <td>{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($headings ?: []) }}" style="text-align: center; padding: 20px; color: #999;">
                        {{ __('said-reports::engine.no_data') }}
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{-- Footer --}}
    <div class="footer">
        @if($logoPath)
            <img src="{{ $logoPath }}" alt="">
        @endif
        <div class="page-number">
            <script type="text/php">
                if (isset($pdf)) {
                    $font = $fontMetrics->getFont('Helvetica');
                    $size = 7;
                    $pageWidth = $pdf->get_width();
                    $y = $pdf->get_height() - 14;
                    $text = "{PAGE_NUM} / {PAGE_COUNT}";
                    $pdf->page_text($pageWidth / 2 - 10, $y, $text, $font, $size, [0.6, 0.6, 0.6]);
                }
            </script>
        </div>
    </div>
</body>
</html>
