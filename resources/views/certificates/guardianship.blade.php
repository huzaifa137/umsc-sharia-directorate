{{-- Certificate of Guardianship.
     Standalone sheet on the shared certificate system: same toolbar, QR code,
     print and PDF behaviour as the other certificates
     (public/js/umsc-certificate.js). The green and gold frame (with the UMSC
     seal and mosque) is one image; every piece of text is live and positioned in
     "design units" (1200 x 849 = A4 landscape) by
     public/css/umsc-certificate-guardianship.css, with a large, readable type
     scale. Long names shrink a little instead of overflowing. --}}
@php
    $record = $application;
    $certType = 'guardianship';
    $titleEn = 'Certificate of Guardianship';
    $orientation = 'landscape';

    $certNo = $record->application_id ?? ('UMSC-GUARDIANSHIP-' . $record->id);
    $guardianName = trim((string) ($application->guardian_name ?? ''));
    $wardName = trim((string) ($application->ward_name ?? ''));
    $downloadFilename = (($wardName !== '' ? preg_replace('/\s+/', '_', $wardName) : 'ward')) . '_GuardianshipCertificate.pdf';

    $issueDate = $application->guardianship_date
        ? \Carbon\Carbon::parse($application->guardianship_date)
        : \App\Services\CertificateVerifier::issuedOn($record);
    $verifyUrl = \App\Services\CertificateVerifier::url($certType, $record->id);
@endphp
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $titleEn }} | {{ $certNo }}</title>
    @include('certificates.partials.style', ['orientation' => 'landscape', 'guardianship' => true])
</head>

<body class="cert-page">

    @include('certificates.partials.actions', ['certNo' => $certNo, 'titleEn' => $titleEn])

    <div class="cert-stage">
        <div class="cert-box">
            <div class="cert-fit">
                <article class="certificate certificate--guardianship" data-orientation="landscape" data-design-width="1200" data-filename="{{ $downloadFilename }}">

                    <img class="gd-frame" src="{{ asset('assets/certificates/guardianship-frame-landscape.png') }}" alt="" aria-hidden="true">

                    <div class="gd-veil" aria-hidden="true"></div>

                    <div class="gd-certno">Certificate No. <b>{{ $certNo }}</b></div>

                    {{-- Header (the UMSC seal is part of the frame artwork) --}}
                    <div class="gd-council">Uganda Muslim Supreme Council</div>
                    <div class="gd-dir">Directorate of Sharia</div>
                    <div class="gd-orn" aria-hidden="true"><i></i><b></b><i></i></div>

                    <h1 class="gd-title">Certificate</h1>
                    <div class="gd-sub"><i></i><span>of Guardianship</span><i></i></div>

                    {{-- Appointment --}}
                    <p class="gd-lead gd-lead--1">This is to certify that</p>
                    <div class="gd-name gd-name--1" data-fit-width="800"><span>{{ $guardianName }}</span></div>

                    <p class="gd-lead gd-lead--2">has been appointed as the lawful guardian of</p>
                    <div class="gd-name gd-name--2" data-fit-width="800"><span>{{ $wardName }}</span></div>

                    <p class="gd-para">
                        to care for, nurture, protect and act in the best interest of the above-named
                        in accordance with Islamic teachings and the laws of Uganda.
                    </p>

                    {{-- Scripture --}}
                    <div class="gd-cols">
                        <div class="gd-col gd-col--quran">
                            <div class="gd-ar" lang="ar" dir="rtl">وَاتَّقُوا اللَّهَ وَاعْلَمُوا أَنَّ اللَّهَ بِكُلِّ شَيْءٍ عَلِيمٌ</div>
                            <div class="gd-en">&ldquo;And fear Allah and know that Allah is All-Aware of everything.&rdquo;</div>
                            <div class="gd-cite">Allah <span class="ar">&#xFDFB;</span> &middot; Surah Al-Baqarah 2:282</div>
                        </div>
                        <div class="gd-colrule" aria-hidden="true"></div>
                        <div class="gd-col gd-col--hadith">
                            <div class="gd-en">&ldquo;Each of you is a shepherd and each of you is responsible for his flock. The leader is a shepherd and he is responsible for his flock&hellip;&rdquo;</div>
                            <div class="gd-cite">The Prophet Muhammad <span class="ar">&#xFDFA;</span> &middot; Sahih Al-Bukhari 893</div>
                        </div>
                    </div>

                    <p class="gd-dua">May Allah <span class="ar">&#xFDFB;</span> grant the guardian wisdom, patience and strength to fulfill this trust with justice, kindness and Taqwa.</p>

                    {{-- Footer --}}
                    <div class="gd-sign">
                        <div class="gd-sign__line"></div>
                        <div class="gd-sign__title">Director of Sharia</div>
                        <div class="gd-sign__sub">Uganda Muslim Supreme Council</div>
                    </div>

                    <div class="gd-date">
                        <div class="gd-date__line"></div>
                        <div class="gd-sign__title">Date of Issue</div>
                        <div class="gd-date__value">{{ $issueDate->format('j F Y') }}</div>
                    </div>

                    <div class="gd-qr" id="qr" data-url="{{ $verifyUrl }}"></div>

                </article>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/umsc-certificate.js') }}"></script>
</body>

</html>
