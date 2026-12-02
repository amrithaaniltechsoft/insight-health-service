<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $v['title'] ?: $defaultTitle }}</title>
<style>
    @page { size: A4 portrait; margin: 0; }
    * { box-sizing: border-box; }
    body {
        margin: 0;
        padding: 0;
        font-family: Helvetica, Arial, sans-serif;
        font-size: 13px;
        color: #000;
        line-height: 1.55;
    }
    .report {
        width: 100%;
    }
    .letterhead {
        display: block;
        width: 100%;
        border-bottom: 2px solid #000;
        margin: 0;
        padding: 0;
    }
    .content {
        padding: 16px 26px 18px 26px;
    }
    table.meta {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
    }
    table.meta td {
        border: none;
        padding: 3px 6px 3px 0;
        vertical-align: top;
        font-size: 13px;
    }
    .meta-lbl {
        font-weight: bold;
    }
    .doc-title {
        text-align: center;
        font-weight: bold;
        font-size: 16px;
        margin: 18px 0 4px 0;
        letter-spacing: 0.4px;
    }
    .consent-note {
        text-align: center;
        font-style: italic;
        font-size: 12px;
        margin-bottom: 16px;
    }
    .section-block {
        margin-bottom: 14px;
    }
    .section-label {
        font-weight: bold;
        margin-bottom: 4px;
    }
    .disclaimer {
        margin-top: 14px;
        margin-bottom: 18px;
        font-size: 12px;
        line-height: 1.5;
    }
    .signed-heading {
        font-weight: bold;
        font-size: 13px;
        margin-bottom: 8px;
    }
    .verified {
        text-align: center;
        font-weight: bold;
        margin-top: 16px;
        font-size: 13px;
    }
    .footer-band {
        display: block;
        width: 100%;
        border-top: 2px solid #000;
        margin-top: 8px;
        padding: 5px 8px;
        text-align: center;
        line-height: 1.4;
        background-color: #e5b243;
        @if (!empty($v['footerBg']))
            background-image: url("{{ $v['footerBg'] }}");
            background-size: 100% 100%;
            background-repeat: no-repeat;
        @endif
        font-size: 13px;
    }
    @include('reports.partials.fixed-frame-css')
</style>
</head>
<body>
    @include('reports.partials.header')
    @include('reports.partials.footer')
    <div class="report">
        <div class="content">
            {{-- Patient Information --}}
            <table class="meta">
                <colgroup>
                    <col style="width: 38%;">
                    <col style="width: 34%;">
                    <col style="width: 28%;">
                </colgroup>
                <tbody>
                    <tr>
                        <td><span class="meta-lbl">Patient Name :</span> {{ $v['patient_name'] }}</td>
                        <td><span class="meta-lbl">Date of Birth :</span> {{ $v['dob'] }}</td>
                        <td><span class="meta-lbl">Patient ID :</span> {{ $v['patient_id'] }}</td>
                    </tr>
                    <tr>
                        <td colspan="2"><span class="meta-lbl">Address :</span> {{ $v['address'] }}</td>
                        <td><span class="meta-lbl">NHS No :</span> {{ $v['nhs_no'] }}</td>
                    </tr>
                    <tr>
                        <td><span class="meta-lbl">Study Description :</span> {{ $v['study_description'] }}</td>
                        <td><span class="meta-lbl">Study Date :</span> {{ $v['study_date'] }}</td>
                        <td><span class="meta-lbl">Referrer :</span> {{ $v['referrer'] }}</td>
                    </tr>
                </tbody>
            </table>

            <div class="doc-title">{{ $v['title'] ?: $defaultTitle }}</div>
            <div class="consent-note">(Verbal consent was obtained for the ultrasound scan)</div>

            {{-- Clinical Indication --}}
            <div class="section-block">
                <span class="section-label">Clinical Indication :</span>
                {{ $v['clinical_indication'] }}
            </div>

            {{-- Scan Findings --}}
            <div class="section-block">
                <div class="section-label">Scan Findings :</div>
                <div style="min-height: 80px;">{!! nl2br(e($v['scan_findings'])) !!}</div>
            </div>

            {{-- Summary --}}
            <div class="section-block">
                <span class="section-label">Summary :</span>
                {!! nl2br(e($v['summary'])) !!}
            </div>

            {{-- Disclaimer & Advice --}}
            <div class="disclaimer">
                {!! nl2br(e($v['disclaimer'])) !!}
            </div>

            {{-- Reported & Signed By --}}
            <div class="signed-heading">Reported &amp; Signed By –</div>
            <table class="meta">
                <colgroup>
                    <col style="width: 50%;">
                    <col style="width: 50%;">
                </colgroup>
                <tbody>
                    <tr>
                        <td><span class="meta-lbl">Sonographer :</span> {{ $v['sonographer'] }}</td>
                        <td><span class="meta-lbl">Chaperone :</span> {{ $v['chaperone'] }}</td>
                    </tr>
                </tbody>
            </table>

            <div class="verified">Electronically Verified: {{ $v['status'] }}</div>
        </div>
    </div>
</body>
</html>
