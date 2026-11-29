<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Certificate of Acceptance of Islam — {{ $application->new_names ?? $application->former_names ?? '' }}</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700&family=Playfair+Display:wght@600;700&family=Amiri:wght@400;700&family=Great+Vibes&display=swap">
    <style>
        html, body {
            margin: 0; padding: 0;
            background: #e8e8e8;
            min-height: 100vh;
        }

        /* Body is now just a centering flex container. The actual
           certificate lives in .page below, which keeps its fixed
           297mm x 210mm size and is centered inside the viewport
           instead of being pinned to the browser's left edge. */
        body {
            display: flex;
            justify-content: center;
            align-items: flex-start;
            padding-top: 70px; /* clears the fixed print bar */
        }

        .page {
            width: 297mm; height: 210mm;
            font-family: 'Times New Roman', serif;
            color: #1a1a1a;
            position: relative;
            background: #fff;
            box-shadow: 0 2px 12px rgba(0,0,0,0.25);
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
        }

        /* ===== Print bar ===== */
        .print-bar {
            position: fixed;
            top: 0; left: 0; right: 0;
            height: 56px;
            background: #0d3b1f;
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 999;
        }
        .print-btn {
            background: #d4a017;
            color: #0d3b1f;
            border: none;
            padding: 10px 26px;
            font-size: 14px;
            font-weight: 700;
            letter-spacing: 1px;
            border-radius: 5px;
            cursor: pointer;
            font-family: 'Playfair Display', 'Times New Roman', serif;
        }
        .print-btn:hover { background: #c49416; }

        .frame { position: absolute; inset: 0; width: 297mm; height: 210mm; z-index: 0; }
        .mosque-bg {
            position: absolute;
            right: 8mm;
            top: 38mm;
            width: 150mm;
            height: auto;
            opacity: 0.22;
            z-index: 1;
            filter: grayscale(10%);
        }

        /* Top-left seal */
        .seal-corner {
            position: absolute;
            top: 11mm; left: 18mm;
            width: 34mm; height: auto;
            z-index: 3;
        }
        .seal-caption {
            position: absolute;
            top: 56mm; left: 8mm;
            width: 54mm;
            text-align: center;
            font-size: 12px;
            font-weight: 700;
            line-height: 1.35;
            letter-spacing: 1.5px;
            color: #0d3b1f;
            z-index: 3;
        }
        .cert-no {
            position: absolute;
            top: 69mm; left: 8mm;
            width: 54mm;
            text-align: center;
            font-size: 14px;
            font-weight: 700;
            color: #1a1a1a;
            z-index: 3;
            letter-spacing: 1px;
        }

        /* Title block: centred over the main column */
        .title-block {
            position: absolute;
            top: 13mm; left: 62mm; width: 146mm;
            text-align: center;
            z-index: 3;
        }
        .title {
            font-family: 'Cinzel', 'Times New Roman', serif;
            font-size: 58px;
            font-weight: 700;
            color: #0d3b1f;
            letter-spacing: 4px;
            margin: 0;
            line-height: 1.05;
            white-space: nowrap;
        }
        .subtitle {
            font-family: 'Playfair Display', serif;
            font-size: 28px;
            color: #0d3b1f;
            margin: 1.5mm 0 0 0;
            font-style: italic;
        }

        /* Arabic verse: top right, below the green sweep */
        .arabic-block {
            position: absolute;
            top: 37mm; right: 12mm;
            width: 88mm;
            text-align: center;
            z-index: 3;
        }
        .arabic-verse {
            font-family: 'Amiri', serif;
            font-size: 27px;
            font-weight: 700;
            color: #b8860b;
            white-space: nowrap;
            direction: rtl;
            margin: 0;
            line-height: 1.5;
        }
        .verse-en {
            font-size: 13.5px;
            font-style: italic;
            color: #222;
            margin: 2mm 0 0 0;
            line-height: 1.5;
        }

        /* Certify body: centred main column */
        .content {
            position: absolute;
            top: 45mm; left: 64mm; width: 138mm;
            text-align: center;
            z-index: 2;
        }
        .certify-line { font-size: 23px; margin: 0 0 1mm 0; }
        .name-display {
            font-family: 'Great Vibes', cursive;
            font-size: 52px;
            color: #0d3b1f;
            text-align: center;
            margin: 0 0 3mm 0;
            line-height: 1.05;
        }
        .name-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8mm;
            margin: 0 0 3mm 0;
            text-align: center;
        }
        .name-cell {
            border-bottom: 1.5px solid #d4a017;
            padding: 0 2mm 2mm 2mm;
        }
        .name-cell .label {
            display: block;
            font-family: 'Playfair Display', serif;
            font-size: 14px;
            letter-spacing: 0.5px;
            color: #333;
            margin-bottom: 1mm;
        }
        .name-cell .value {
            display: block;
            font-family: 'Playfair Display', serif;
            font-weight: 700;
            font-size: 21px;
            line-height: 1.25;
            color: #0d3b1f;
        }
        .paragraph {
            font-size: 23px;
            line-height: 1.45;
            margin: 0 0 3mm 0;
        }
        .dua {
            font-style: italic;
            font-size: 20px;
            line-height: 1.45;
            margin: 0;
        }

        /* ===== Bottom row: Signature | Date of Issue | Mosque ===== */
        .bottom-row {
            position: absolute;
            left: 112mm; right: 14mm; bottom: 12mm;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 6mm;
            z-index: 3;
        }

        .sig-col {
            width: 70mm;
            text-align: center;
        }
        .sig-line { width: 100%; border-top: 1.5px solid #333; margin-bottom: 1.5mm; }
        .sig-name {
            font-family: 'Playfair Display', serif;
            font-weight: 700;
            font-size: 13.5px;
            color: #0d3b1f;
            letter-spacing: 0.5px;
        }
        .sig-title {
            font-size: 11px;
            color: #333;
            letter-spacing: 1px;
            margin-top: 0.5mm;
        }
        .ameen-note {
            font-style: italic;
            font-size: 11.5px;
            color: #222;
            line-height: 1.4;
            margin-top: 2mm;
        }

        .meta-col {
            text-align: center;
            font-size: 14px;
            line-height: 1.35;
            color: #1a1a1a;
        }
        .meta-col strong {
            display: block;
            font-size: 14px;
            margin-bottom: 0.5mm;
            color: #0d3b1f;
            font-family: 'Playfair Display', serif;
        }
        .meta-col--date { width: 34mm; }
        .meta-col--mosque { width: 46mm; }
        .meta-col .sub { font-size: 12.5px; }

        /* QR: right side, on a white tile so it scans over the artwork */
        .qr-wrap {
            position: absolute;
            left: 246mm; bottom: 46mm;
            width: 34mm;
            text-align: center;
            z-index: 3;
        }
        .qr-wrap .qr-cap {
            font-family: 'Playfair Display', serif;
            font-size: 10.5px;
            font-weight: 700;
            color: #0d3b1f;
            line-height: 1.25;
            margin-bottom: 1.5mm;
        }
        .qr {
            width: 28mm; height: 28mm;
            margin: 0 auto;
            padding: 2mm;
            background: #fff;
            border: 1px solid #d4a017;
            border-radius: 2mm;
            box-sizing: content-box;
        }
        .qr img, .qr canvas { width: 100% !important; height: 100% !important; display: block; }

        /* ===== Print handling =====
           The print bar and gray backdrop/shadow should never show up on
           the printed page — only the certificate itself, sized exactly
           to the paper. */
        @media print {
            .print-bar { display: none; }
            html, body {
                background: #fff;
                padding-top: 0;
                display: block;
            }
            .page {
                box-shadow: none;
                margin: 0;
            }
            @page {
                size: 297mm 210mm landscape;
                margin: 0;
            }
        }
    </style>
</head>
<body>

    <div class="print-bar">
        <button class="print-btn" onclick="window.print()">PRINT CERTIFICATE</button>
    </div>

    <div class="page">
        @php
            $issueDate = $application->conversion_date ?? $application->created_at ?? now();
            $verifyUrl = \App\Services\CertificateVerifier::url('convert', $application->id);
        @endphp

        <img src="{{ asset('assets/certificates/convert-frame-landscape.png') }}" class="frame" alt="frame">

        <img src="{{ asset('assets/certificates/umsc-seal.png') }}" class="seal-corner" alt="UMSC seal">

        <div class="seal-caption">
            DIRECTORATE OF SHARIAH<br>(UMSC)
        </div>

        <div class="cert-no">{{ $certificateNumber }}</div>

        <div class="title-block">
            <h1 class="title">CERTIFICATE</h1>
            <p class="subtitle">of Acceptance of Islam</p>
        </div>

        <div class="arabic-block">
            <p class="arabic-verse">وَمَن يَبْتَغِ غَيْرَ الْإِسْلَامِ دِينًا</p>
            <p class="verse-en">
                &ldquo;And whoever seeks a religion other than Islam,<br>
                it will never be accepted from him,<br>
                and he will be in the Hereafter among the losers.&rdquo;<br>
                (Surah Al-Imran : 85)
            </p>
        </div>

        <div class="content">
            <p class="certify-line">This is to certify that</p>
            <p class="name-display">{{ $application->new_names ?? $application->former_names ?? '' }}</p>

            <div class="name-grid">
                <div class="name-cell">
                    <span class="label">Former Name</span>
                    <span class="value">{{ $application->former_names ?? '' }}</span>
                </div>
                <div class="name-cell">
                    <span class="label">New Muslim Name</span>
                    <span class="value">{{ $application->new_names ?? '' }}</span>
                </div>
            </div>

            <p class="paragraph">
                has sincerely embraced Islam and has been accepted into the Ummah of Prophet Muhammad
                <span style="font-family: 'Amiri', serif;">ﷺ</span> on this blessed day.
            </p>

            <p class="dua">
                May Allah <span style="font-family: 'Amiri', serif;">ﷻ</span> strengthen
                {{ ($application->gender ?? 'male') === 'female' ? 'her' : (($application->gender ?? '') === 'male' ? 'him' : 'them') }}
                in faith, grant
                {{ ($application->gender ?? 'male') === 'female' ? 'her' : (($application->gender ?? '') === 'male' ? 'him' : 'them') }}
                knowledge and righteous deeds, and make
                {{ ($application->gender ?? 'male') === 'female' ? 'her' : (($application->gender ?? '') === 'male' ? 'him' : 'them') }}
                a source of goodness in this world and the Hereafter.
            </p>
        </div>

        {{-- QR: drawn in the browser from the verification URL (same method as the other certificates).
             The qrserver image is only a fallback if the QR script cannot load; it is replaced as soon as the script runs. --}}
        <div class="qr-wrap">
            <div class="qr-cap">Scan to verify<br>this certificate</div>
            <div class="qr" id="qr" data-url="{{ $verifyUrl }}">
                @if(!empty($qrCode))
                    <img src="{{ $qrCode }}" alt="QR">
                @endif
            </div>
        </div>

        <div class="bottom-row">
            <div class="sig-col">
                <div class="sig-line"></div>
                <div class="sig-name">PROF. DR. ZIYAD S. LUBANGA</div>
                <div class="sig-title">DIRECTOR OF SHARIAH (UMSC)</div>
                <div class="ameen-note">
                    O Allah! Accept them into Islam with sincerity,<br>
                    and guide them on the Straight Path. (Ameen)
                </div>
            </div>

            <div class="meta-col meta-col--date">
                <strong>Date of Issue</strong>
                {{ \Carbon\Carbon::parse($issueDate)->format('d-M-Y') }}
            </div>

            <div class="meta-col meta-col--mosque">
                <strong>Mosque</strong>
                {{ $application->mosque_name ?? 'Gaddafi National Mosque' }}<br>
                <span class="sub">{{ $application->conversion_place ?? $application->mosque_location ?? 'Kampala, Uganda' }}</span>
            </div>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        (function () {
            var el = document.getElementById('qr');
            if (!el || !window.QRCode) return;   // keep the fallback image if the library is unavailable
            try {
                el.innerHTML = '';
                new window.QRCode(el, {
                    text: el.getAttribute('data-url'),
                    width: 256, height: 256,
                    colorDark: '#0d4b1e', colorLight: '#ffffff',
                    correctLevel: window.QRCode.CorrectLevel.M
                });
            } catch (e) { /* leave the element as is */ }
        })();
    </script>

</body>
</html>