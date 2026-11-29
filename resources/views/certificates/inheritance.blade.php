{{-- Certificate of Inheritance.
     Standalone sheet that reproduces the approved design exactly (green and gold
     artwork border, emblem, Bismillah, ribbon title, estate ledger, signature
     block and QR), so it does not use the generic certificates.layout.
     All fixed artwork (border, emblem, ribbon, rules, icons) is one transparent
     image; every piece of text is live and positioned in "design units"
     (1536 x 1086 = the approved artwork on an A4 landscape sheet) by
     public/css/umsc-certificate-inheritance.css. The toolbar, QR code, print and
     PDF behaviour are shared with the other certificates
     (public/js/umsc-certificate.js). --}}
@php
    $record = $application;
    $certType = 'inheritance';
    $titleEn = 'Certificate of Inheritance';
    $orientation = 'landscape';

    $certNo = $record->application_id ?? ('UMSC-INHERITANCE-' . $record->id);
    $deceased = trim((string) ($application->deceased_name ?? 'estate'));
    $downloadFilename = ($deceased !== '' ? $deceased : 'estate') . '_InheritanceCertificate.pdf';

    $gross = (float) ($application->total_estate_value ?? 0);
    $netEstate = $gross
        - ($application->outstanding_debts ?? 0)
        - ($application->funeral_expenses ?? 0)
        - ($application->unpaid_zakat ?? 0)
        - ($application->other_liabilities ?? 0);

    $diedOn = $application->date_of_death ? \Carbon\Carbon::parse($application->date_of_death)->format('j F Y') : null;
    $diedAt = trim((string) ($application->place_of_death ?? ''));
    $dash = fn ($v) => (trim((string) $v) !== '') ? trim((string) $v) : '—';
    $up = fn ($s) => mb_strtoupper(trim((string) $s), 'UTF-8');

    $issuedOn = \App\Services\CertificateVerifier::issuedOn($record);
    $verifyUrl = \App\Services\CertificateVerifier::url($certType, $record->id);
    $place = $up($record->officer_district ?? 'Uganda');
@endphp
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $titleEn }} | {{ $certNo }}</title>
    @include('certificates.partials.style', ['orientation' => 'landscape', 'inheritance' => true])
</head>

<body class="cert-page">

    @include('certificates.partials.actions', ['certNo' => $certNo, 'titleEn' => $titleEn])

    <div class="cert-stage">
        <div class="cert-box">
            <div class="cert-fit">
                <article class="certificate certificate--inheritance" data-orientation="landscape" data-filename="{{ $downloadFilename }}">

                    <div class="in-watermark" aria-hidden="true"></div>
                    <img class="in-art" src="{{ asset('assets/certificates/inheritance-artwork-landscape.png') }}" alt="" aria-hidden="true">

                    {{-- Header --}}
                    <div class="in-certno">
                        <div class="in-certno__label">Certificate No.</div>
                        <div class="in-certno__value">{{ $certNo }}</div>
                    </div>

                    <div class="in-org">
                        <span>Uganda Muslim</span>
                        <span>Supreme Council</span>
                    </div>
                    <div class="in-dir">Directorate of Sharia</div>

                    <h1 class="in-title">{{ $titleEn }}</h1>

                    <p class="in-statement">
                        This is to certify that the estate of the person named below has been assessed and distributed<br>
                        among the rightful heirs in accordance with the Islamic law of inheritance (Fara&rsquo;id), under the<br>
                        authority of the Directorate of Sharia of the Uganda Muslim Supreme Council.
                    </p>

                    {{-- Deceased --}}
                    <svg class="in-pill-bg" viewBox="0 0 367 44" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
                        <defs>
                            <linearGradient id="inPillGold" x1="0" y1="0" x2="1" y2="0">
                                <stop offset="0" stop-color="#a97b10" />
                                <stop offset=".5" stop-color="#e0bb4a" />
                                <stop offset="1" stop-color="#a97b10" />
                            </linearGradient>
                        </defs>
                        <path d="M24 1.5 H343 L365.5 22 L343 42.5 H24 L1.5 22 Z" fill="none" stroke="url(#inPillGold)" stroke-width="3" />
                        <path d="M26 5.5 H341 L360 22 L341 38.5 H26 L7 22 Z" fill="#0a4a22" />
                    </svg>
                    <div class="in-pill">Estate of the late</div>

                    <div class="in-name" data-fit-width="600"><span>{{ $deceased }}</span></div>

                    @if ($diedOn || $diedAt !== '')
                        <div class="in-passed" data-fit-width="760">
                            <span>Passed away
                                @if ($diedOn && $diedAt !== '')on <b>{{ $diedOn }} at {{ $diedAt }}</b>
                                @elseif ($diedOn)on <b>{{ $diedOn }}</b>
                                @else at <b>{{ $diedAt }}</b>@endif
                            </span>
                        </div>
                    @endif

                    {{-- Estate ledger --}}
                    <div class="in-table in-table--l">
                        <div class="in-row"><div class="in-lbl">Applicant</div><div class="in-val" data-fit-width="290"><span>{{ $dash($application->applicant_name ?? '') }}</span></div></div>
                        <div class="in-row"><div class="in-lbl">Gross estate (UGX)</div><div class="in-val" data-fit-width="290"><span>{{ number_format($gross) }}</span></div></div>
                        <div class="in-row"><div class="in-lbl">District</div><div class="in-val" data-fit-width="290"><span>{{ $dash($up($application->officer_district ?? '')) }}</span></div></div>
                    </div>
                    <div class="in-table in-table--r">
                        <div class="in-row"><div class="in-lbl">Relationship</div><div class="in-val" data-fit-width="255"><span>{{ $dash($application->relationship ?? '') }}</span></div></div>
                        <div class="in-row"><div class="in-lbl">Net estate (UGX)</div><div class="in-val" data-fit-width="255"><span>{{ number_format(max($netEstate, 0)) }}</span></div></div>
                        <div class="in-row"><div class="in-lbl">Region</div><div class="in-val" data-fit-width="255"><span>{{ $dash($application->officer_region ?? '') }}</span></div></div>
                    </div>

                    {{-- Epigraph --}}
                    <p class="in-quote">
                        &ldquo;For men is a share of what the parents and close relatives leave,<br>
                        and for women is a share of what the parents and close relatives leave.&rdquo;
                    </p>
                    <div class="in-surah">Surah An-Nisa 4:7</div>

                    {{-- Footer --}}
                    <div class="in-sign">
                        <div class="in-sign__name">Prof. Dr. Ziyad S. Lubanga</div>
                        <div class="in-sign__role">Director of Sharia, Uganda Muslim Supreme Council</div>
                    </div>

                    <div class="in-date">
                        <small>Date of issue</small>
                        <strong>{{ $issuedOn->format('j F Y') }}</strong>
                    </div>
                    <div class="in-place">
                        <small>Place of issue</small>
                        <strong data-fit-width="190"><span>{{ $place }}</span></strong>
                    </div>

                    <div class="in-qr" id="qr" data-url="{{ $verifyUrl }}"></div>
                    <div class="in-scan">Scan to verify this certificate</div>

                </article>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/umsc-certificate.js') }}"></script>
</body>

</html>
