<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 31px 28px 51px; }
        * { box-sizing: border-box; }
        body { color: #111111; font-family: DejaVu Sans, sans-serif; font-size: 8pt; margin: 0; }
        table { border-collapse: collapse; page-break-inside: auto; width: 100%; }
        .document-header { border: 0.4pt solid #333333; margin-bottom: 11pt; }
        .logo-space { border-right: 0.4pt solid #333333; height: 48pt; text-align: center; width: 19%; }
        .institutional-logo { height: 38pt; margin-top: 5pt; width: auto; }
        .document-title { font-size: 11pt; font-weight: bold; line-height: 1.45; text-align: center; }
        .document-subtitle { font-size: 8.5pt; font-weight: bold; }
        .document-reference { border-left: 0.4pt solid #333333; text-align: center; width: 19%; }
        .document-reference-label { background: #777777; color: #FFFFFF; font-size: 7pt; font-weight: bold; padding: 3.5pt; }
        .document-reference-value { font-size: 7pt; padding: 4.3pt; }
        .section-title { background: #777777; border: 0.4pt solid #333333; color: #FFFFFF; font-size: 9pt; font-weight: bold; margin-top: 11pt; padding: 4pt 5.6pt; text-align: center; }
        .information-grid { margin-top: 0; }
        .information-grid th, .information-grid td { border: 0.4pt solid #333333; padding: 4.5pt 5.6pt; }
        .information-grid th { background: #10095B; color: #FFFFFF; font-size: 7.5pt; text-align: left; width: 18%; }
        .information-grid td { width: 32%; }
        .operational-table { margin-top: 0; table-layout: fixed; }
        .operational-table th, .operational-table td { border: 0.4pt solid #333333; padding: 4.3pt 4.5pt; vertical-align: top; word-wrap: break-word; }
        .operational-table thead { display: table-header-group; }
        .operational-table tr, .information-grid tr { page-break-inside: auto; }
        .operational-table th { background: #10095B; color: #FFFFFF; font-size: 7.3pt; text-align: center; }
        .operational-table tr:nth-child(even) td { background: #F5F6F8; }
        .align-right { text-align: right; }
        .align-center { text-align: center; }
        .muted { color: #555555; }
        .cancelled { color: #8A1F11; font-weight: bold; }
        .empty-message { border: 0.4pt solid #333333; padding: 8.5pt; text-align: center; }
        .footer { bottom: -37pt; color: #333333; font-size: 6.7pt; left: 0; position: fixed; right: 0; }
        .footer-rule { border-top: 0.4pt solid #333333; margin-bottom: 4pt; }
        .footer-left { width: 78%; }
        .footer-right { margin-left: 78%; text-align: right; width: 22%; }
        .page-number:after { content: counter(page); }
        table, tr, th, td { height: auto !important; max-height: none !important; }
    </style>
</head>
<body>
    {{ $slot }}
</body>
</html>
