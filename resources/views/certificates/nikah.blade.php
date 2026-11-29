{{-- Certificate of Marriage (Nikah).
     Standalone sheet: it reproduces the approved design exactly (green and gold
     artwork border, emblem, ribbon title, photographs, statement, signature
     block and QR), so it does not use the generic certificates.layout.
     Every element is positioned in "design units" (1491 x 1055, the size of the
     approved artwork) by public/css/umsc-certificate-nikah.css. The toolbar,
     QR code, print and PDF behaviour are shared with the other certificates
     (public/js/umsc-certificate.js). --}}
@php
    $record = $application;
    $certType = 'nikah';
    $titleEn = 'Certificate of Marriage';
    $orientation = 'landscape';

    $certNo = $record->application_id ?? ('UMSC-NIKAH-' . $record->id);
    $groomGiven = trim((string) ($application->groom_given_name ?? ''));
    $groomSur = trim((string) ($application->groom_surname ?? ''));
    $brideGiven = trim((string) ($application->bride_given_name ?? ''));
    $brideSur = trim((string) ($application->bride_surname ?? ''));
    $downloadFilename = (($groomGiven ?: 'groom') . '_' . ($brideGiven ?: 'bride')) . '_NikahCertificate.pdf';

    // Names are printed in capitals, given name above surname, exactly as in the design.
    $up = fn ($s) => mb_strtoupper(trim((string) $s), 'UTF-8');
    $groomLines = array_values(array_filter([$up($groomGiven), $up($groomSur)], 'strlen'));
    $brideLines = array_values(array_filter([$up($brideGiven), $up($brideSur)], 'strlen'));

    $w1 = $up(trim(($application->witness1_given_name ?? '') . ' ' . ($application->witness1_surname ?? '')));
    $w2 = $up(trim(($application->witness2_given_name ?? '') . ' ' . ($application->witness2_surname ?? '')));
    $witnesses = array_values(array_filter([$w1, $w2], 'strlen'));

    $masjid = $up($application->masjid_name ?? 'UMSC Headquarters');
    $imam = trim((string) ($application->imam_name ?? ''));

    $issuedOn = \App\Services\CertificateVerifier::issuedOn($record);
    $verifyUrl = \App\Services\CertificateVerifier::url($certType, $record->id);
    $verifyCode = \App\Services\CertificateVerifier::code($certType, $record->id);
    $place = $record->officer_district ?? 'Uganda';
@endphp
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $titleEn }} | {{ $certNo }}</title>
    @include('certificates.partials.style', ['orientation' => 'landscape', 'nikah' => true])
</head>

<body class="cert-page">

    @include('certificates.partials.actions', ['certNo' => $certNo, 'titleEn' => $titleEn])

    <div class="cert-stage">
        <div class="cert-box">
            <div class="cert-fit">
                <article class="certificate certificate--nikah" data-orientation="landscape" data-filename="{{ $downloadFilename }}">

                    <img class="nk-frame" src="{{ asset('assets/certificates/nikah-frame-landscape.png') }}" alt="" aria-hidden="true">
                    <div class="nk-watermark" aria-hidden="true"></div>

                    {{-- Header --}}
                    <div class="nk-bismillah" lang="ar" dir="rtl">بسم الله الرحمن الرحيم</div>

                    <div class="nk-certno">
                        <div class="nk-certno__label">Certificate no.</div>
                        <div class="nk-certno__value">{{ $certNo }}</div>
                    </div>

                    <img class="nk-emblem" src="{{ asset('assets/certificates/nikah-emblem.png') }}" alt="UMSC emblem">

                    <div class="nk-org">Uganda Muslim Supreme Council</div>
                    <div class="nk-dir">
                        <span>Directorate of Sharia</span><i aria-hidden="true"></i><span class="ar" lang="ar" dir="rtl">مديرية الشريعة</span>
                    </div>

                    {{-- Ribbon title --}}
                    <svg class="nk-ribbon" viewBox="0 0 992 76" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
                        <defs>
                            <linearGradient id="nkRibGold" x1="0" y1="0" x2="1" y2="0">
                                <stop offset="0" stop-color="#a97b10" />
                                <stop offset=".5" stop-color="#d9b13d" />
                                <stop offset="1" stop-color="#a97b10" />
                            </linearGradient>
                        </defs>
                        <path d="M32 2 H960 C960 15 970 21 981 28 C987 32 990 35 990 38 C990 41 987 44 981 48 C970 55 960 61 960 74 H32 C32 61 22 55 11 48 C5 44 2 41 2 38 C2 35 5 32 11 28 C22 21 32 15 32 2 Z" fill="none" stroke="url(#nkRibGold)" stroke-width="3.2" />
                        <path d="M38 8.5 H954 C955 19 962 25 972 31 C978 34.5 981 36.5 981 38 C981 39.5 978 41.5 972 45 C962 51 955 57 954 67.5 H38 C37 57 30 51 20 45 C14 41.5 11 39.5 11 38 C11 36.5 14 34.5 20 31 C30 25 37 19 38 8.5 Z" fill="#0b4a22" stroke="#fdf8e6" stroke-width="2" />
                    </svg>
                    <h1 class="nk-title">{{ $titleEn }}</h1>

                    <div class="nk-title-ar-wrap">
                        <i class="nk-rule nk-rule--l"></i>
                        <div class="nk-title-ar" lang="ar" dir="rtl">شهادة زواج</div>
                        <i class="nk-rule nk-rule--r"></i>
                    </div>

                    <p class="nk-certify">This is to certify that the marriage (Nikah) between</p>

                    {{-- Parties --}}
                    <div class="nk-photo nk-photo--l {{ $application->groom_photo_path ? '' : 'is-empty' }}">
                        @if ($application->groom_photo_path)
                            <img src="{{ asset('storage/' . $application->groom_photo_path) }}" alt="Groom">
                        @endif
                    </div>
                    <div class="nk-photo nk-photo--r {{ $application->bride_photo_path ? '' : 'is-empty' }}">
                        @if ($application->bride_photo_path)
                            <img src="{{ asset('storage/' . $application->bride_photo_path) }}" alt="Bride">
                        @endif
                    </div>

                    <div class="nk-party nk-party--l">
                        <div class="nk-pill">The Groom</div>
                        <div class="nk-name" data-fit-width="236">
                            @foreach ($groomLines as $line)<span>{{ $line }}</span>@endforeach
                        </div>
                    </div>
                    <div class="nk-vrule nk-vrule--1"></div>
                    <div class="nk-amp" aria-hidden="true">
                        <svg viewBox="0 0 108.9 104.1" xmlns="http://www.w3.org/2000/svg" focusable="false">@include('certificates.partials.nikah-ampersand')</svg>
                    </div>
                    <div class="nk-vrule nk-vrule--2"></div>
                    <div class="nk-party nk-party--r">
                        <div class="nk-pill">The Bride</div>
                        <div class="nk-name" data-fit-width="236">
                            @foreach ($brideLines as $line)<span>{{ $line }}</span>@endforeach
                        </div>
                    </div>

                    {{-- Statement --}}
                    <p class="nk-statement" data-fit-lines="3">
                        was solemnised in accordance with Islamic Sharia at <b>{{ $masjid }}</b>@if ($imam !== ''), officiated by <strong>{{ $imam }}</strong>@endif,
                        @if (count($witnesses))
                            in the presence of
                            @foreach ($witnesses as $i => $wname)<b>{{ $wname }}</b>@if ($i < count($witnesses) - 2), @elseif ($i === count($witnesses) - 2) and @endif @endforeach,
                            and has
                        @else
                            and has
                        @endif
                        been entered in the register of the Directorate of Sharia of the Uganda Muslim Supreme Council.
                    </p>

                    <div class="nk-dua-wrap">
                        <i class="nk-rule nk-rule--dl"></i>
                        <div class="nk-dua-ar" lang="ar" dir="rtl">بارك الله لكما وبارك عليكما وجمع بيتكما في خير</div>
                        <i class="nk-rule nk-rule--dr"></i>
                    </div>
                    <p class="nk-dua-en">May Allah bless you both, shower His blessings upon you, and unite you in goodness.</p>

                    {{-- Footer --}}
                    <div class="nk-hline"></div>

                    <div class="nk-sign">
                        <div class="nk-sign__line"></div>
                        <div class="nk-sign__name">Prof. Dr. Ziyad S. Lubanga</div>
                        <div class="nk-sign__role">Director of Sharia, Uganda Muslim Supreme Council</div>
                        <div class="nk-sign__ar" lang="ar" dir="rtl">مدير الشريعة</div>
                    </div>

                    <div class="nk-vdiv nk-vdiv--1"></div>
                    <div class="nk-issue">
                        <small>Date of issue</small>
                        <strong>{{ $issuedOn->format('j F Y') }}</strong>
                        <small class="nk-issue__gap">Place of issue</small>
                        <strong>{{ $place }}</strong>
                    </div>
                    <div class="nk-vdiv nk-vdiv--2"></div>

                    <div class="nk-verify">
                        <small>Scan to check this certificate</small>
                        <div class="nk-verify__code">{{ $verifyCode }}</div>
                    </div>
                    <div class="nk-qr" id="qr" data-url="{{ $verifyUrl }}"></div>

                </article>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/umsc-certificate.js') }}"></script>
</body>

</html>
