{{-- Certificate of Nikah.
     Standalone sheet reproducing the approved "Elegant Green and Gold" design:
     swept green and gold border, emblem, ribbon title, framed photographs,
     ampersand, blessing, signature block and QR. It does not use the generic
     certificates.layout. Every element is positioned in design units
     (1536 x 1086, an A4 landscape sheet) by public/css/umsc-certificate-nikah.css.
     The toolbar, QR code, print and PDF behaviour are shared with the other
     certificates (public/js/umsc-certificate.js). --}}
@php
    // Cache-busting: the browser must never serve an older copy of the certificate artwork, stylesheet or script.
    $v = function (string $path) {
        $file = public_path($path);
        return asset($path) . '?v=' . (is_file($file) ? filemtime($file) : time());
    };
    $record = $application;
    $certType = 'nikah';
    $titleEn = 'Certificate of Nikah';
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

    $issuedOn = \App\Services\CertificateVerifier::issuedOn($record);
    $verifyUrl = \App\Services\CertificateVerifier::url($certType, $record->id);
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

                    <div class="nk-watermark" aria-hidden="true"></div>
                    <img class="nk-frame" src="{{ $v('assets/certificates/nikah-frame-landscape.png') }}" alt="" aria-hidden="true">

                    {{-- Header --}}
                    <div class="nk-bismillah" lang="ar" dir="rtl"><span class="nk-fit" data-target-width="300">بسم الله الرحمن الرحيم</span></div>

                    <img class="nk-emblem" src="{{ $v('assets/certificates/nikah-emblem.png') }}" alt="UMSC emblem">

                    <div class="nk-org"><span class="nk-fit" data-target-width="684">UGANDA MUSLIM SUPREME COUNCIL</span></div>
                    <div class="nk-dir">
                        <span class="en nk-fit" data-target-width="310">DIRECTORATE OF SHARIA</span><i aria-hidden="true"></i><span class="ar nk-fit" lang="ar" dir="rtl" data-target-width="158">مديرية الشريعة</span>
                    </div>

                    {{-- Ribbon title --}}
                    <img class="nk-ribbon" src="{{ $v('assets/certificates/nikah-ribbon.png') }}" alt="" aria-hidden="true">
                    <h1 class="nk-title"><span class="nk-fit" data-target-width="777">{{ $titleEn }}</span></h1>
                    <img class="nk-divider" src="{{ $v('assets/certificates/nikah-divider.png') }}" alt="" aria-hidden="true">

                    <p class="nk-certify">This is to certify that the marriage (Nikah) has been solemnised<br>in accordance with the Islamic Sharia.</p>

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

                    <div class="nk-pill nk-pill--l"><span class="nk-fit" data-target-width="131">The Groom</span></div>
                    <div class="nk-pill nk-pill--r"><span class="nk-fit" data-target-width="116">The Bride</span></div>

                    <div class="nk-name nk-name--l" data-fit-width="250">
                        @foreach ($groomLines as $line)<span>{{ $line }}</span>@endforeach
                    </div>
                    <div class="nk-name nk-name--r" data-fit-width="250">
                        @foreach ($brideLines as $line)<span>{{ $line }}</span>@endforeach
                    </div>

                    <i class="nk-rule nk-rule--l" aria-hidden="true"></i>
                    <img class="nk-amp" src="{{ $v('assets/certificates/nikah-ampersand.png') }}" alt="&amp;">
                    <i class="nk-rule nk-rule--r" aria-hidden="true"></i>

                    {{-- Blessing --}}
                    <p class="nk-dua">May Allah bless you both, shower His blessings upon you,<br>and unite you in goodness.</p>

                    {{-- Footer --}}
                    <i class="nk-sign__line" aria-hidden="true"></i>
                    <div class="nk-sign__name">Prof. Dr. Ziyad S. Lubanga</div>
                    <div class="nk-sign__role">Director of Sharia, Uganda Muslim Supreme Council</div>

                    <i class="nk-vdiv nk-vdiv--1" aria-hidden="true"></i>
                    <div class="nk-issue__l1">Date of Issue</div>
                    <div class="nk-issue__v1">{{ $issuedOn->format('j F Y') }}</div>
                    <div class="nk-issue__l2">Place of Issue</div>
                    <div class="nk-issue__v2">{{ $place }}</div>
                    <i class="nk-vdiv nk-vdiv--2" aria-hidden="true"></i>

                    <i class="nk-verify__line" aria-hidden="true"></i>
                    <div class="nk-verify__text">Scan to verify this certificate</div>
                    <div class="nk-qr" id="qr" data-url="{{ $verifyUrl }}"></div>

                </article>
            </div>
        </div>
    </div>

    <script src="{{ $v('js/umsc-certificate.js') }}"></script>
</body>

</html>
