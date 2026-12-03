<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $handover->document_number }} — Berita Acara Serah Terima</title>
    <style>
        @page { size: A4; margin: 1.5cm; }
        * { box-sizing: border-box; }
        body { font-family: "Times New Roman", Times, serif; color: #111; font-size: 12pt; line-height: 1.5; margin: 0; }
        .page { max-width: 21cm; margin: 0 auto; padding: 1.5cm; background: #fff; }
        .print-button { position: fixed; top: 1rem; right: 1rem; padding: .6rem 1rem; background: #1d4ed8; color: #fff; border: 0; border-radius: .35rem; cursor: pointer; font-family: Arial, sans-serif; font-size: 10pt; }
        .header { text-align: center; border-bottom: 3px double #111; padding-bottom: .75rem; margin-bottom: 1.25rem; }
        .header h1 { font-size: 14pt; margin: 0; letter-spacing: .05em; }
        .header h2 { font-size: 12pt; margin: .25rem 0 0; font-weight: normal; }
        .doc-number { margin-top: .35rem; font-size: 10pt; }
        .intro { margin: 1rem 0; text-align: justify; }
        table.detail { width: 100%; border-collapse: collapse; margin: 1rem 0; }
        table.detail th, table.detail td { border: 1px solid #333; padding: .4rem .5rem; text-align: left; vertical-align: top; }
        table.detail th { width: 32%; background: #f2f2f2; font-weight: bold; }
        .signature { width: 100%; border-collapse: collapse; margin-top: 2.5rem; }
        .signature td { width: 50%; text-align: center; vertical-align: top; padding: 0 .5rem; }
        .signature .space { height: 4.5rem; }
        .signature .name { font-weight: bold; text-decoration: underline; }
        .muted { color: #555; font-size: 10pt; }
        @media print { .print-button { display: none; } .page { padding: 0; } }
    </style>
</head>
<body>
<button class="print-button" onclick="window.print()">Cetak / Simpan PDF</button>

<div class="page">
    <div class="header">
        <h1>RUMAH SAKIT AZRA</h1>
        <h2>BERITA ACARA SERAH TERIMA ASET</h2>
        <div class="doc-number">Nomor: {{ $handover->document_number }}</div>
    </div>

    <p class="intro">
        Pada hari ini, {{ $handover->handover_date->locale('id')->translatedFormat('l') }}, tanggal
        {{ $handover->handover_date->locale('id')->translatedFormat('d F Y') }}, telah dilakukan serah terima aset
        tetap milik Rumah Sakit Azra dengan rincian sebagai berikut:
    </p>

    <table class="detail">
        <tr>
            <th>Nama Aset</th>
            <td>{{ $handover->fixedAsset?->nama_fixed_asset ?: '-' }}</td>
        </tr>
        <tr>
            <th>Kode Aset</th>
            <td>{{ $handover->fixedAsset?->kode ?: '-' }}</td>
        </tr>
        <tr>
            <th>Lokasi</th>
            <td>{{ $handover->location?->name ?? $handover->fixedAsset?->location?->name ?? '-' }}</td>
        </tr>
        <tr>
            <th>Kondisi</th>
            <td>{{ $handover->conditionRef?->name ?? '-' }}</td>
        </tr>
        <tr>
            <th>Status Aset</th>
            <td>{{ $handover->statusRef?->name ?? '-' }}</td>
        </tr>
        <tr>
            <th>PIC Lama</th>
            <td>{{ $handover->from_pic_name ?: '-' }} ({{ $handover->fromUnit?->nama_unit ?? '-' }})</td>
        </tr>
        <tr>
            <th>PIC Baru</th>
            <td>{{ $handover->to_pic_name }} ({{ $handover->toUnit?->nama_unit ?? '-' }})</td>
        </tr>
        <tr>
            <th>Catatan</th>
            <td>{{ $handover->notes ?: '-' }}</td>
        </tr>
    </table>

    <p class="intro">
        Aset tersebut diserahkan oleh <strong>{{ $handover->from_pic_name ?: '-' }}</strong> kepada
        <strong>{{ $handover->to_pic_name }}</strong> dan sejak tanggal tersebut menjadi tanggung jawab
        PIC baru. Berita acara ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya.
    </p>

    <table class="signature">
        <tr>
            <td>
                <div>Yang Menyerahkan,</div>
                <div class="space"></div>
                <div class="name">{{ $handover->from_pic_name ?: '-' }}</div>
                <div class="muted">{{ $handover->fromUnit?->nama_unit ?? '-' }}</div>
            </td>
            <td>
                <div>Yang Menerima,</div>
                <div class="space"></div>
                <div class="name">{{ $handover->to_pic_name }}</div>
                <div class="muted">{{ $handover->toUnit?->nama_unit ?? '-' }}</div>
            </td>
        </tr>
    </table>
</div>
</body>
</html>
