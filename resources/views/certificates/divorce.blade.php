{{-- Certificate of Divorce.
     Standalone sheet that reproduces the approved design exactly (green and gold
     artwork border, emblem, ribbon title, photographs, party names, signature
     block), so it does not use the generic certificates.layout.
     All fixed artwork (borders, corner sweeps, ribbon, rules, mosque
     watermark) is one image; every piece of text, both photographs, their frames
     and the HUSBAND / WIFE labels are live and positioned in "design units"
     (1536 x 1086 = the approved artwork on an A4 landscape sheet) by
     public/css/umsc-certificate-divorce.css. The toolbar, QR code, print and
     PDF behaviour are shared with the other certificates
     (public/js/umsc-certificate.js). --}}
@php
    $record = $application;
    $certType = 'divorce';
    $titleEn = 'Certificate of Divorce';
    $orientation = 'landscape';

    $certNo = $record->application_id ?? ('UMSC-DIVORCE-' . $record->id);
    $groomGiven = trim((string) ($application->groom_given_name ?? ''));
    $groomSur = trim((string) ($application->groom_surname ?? ''));
    $brideGiven = trim((string) ($application->bride_given_name ?? ''));
    $brideSur = trim((string) ($application->bride_surname ?? ''));
    $husbandName = trim($groomGiven . ' ' . $groomSur);
    $wifeName = trim($brideGiven . ' ' . $brideSur);
    $downloadFilename = (($groomGiven ?: 'husband') . '_' . ($brideGiven ?: 'wife')) . '_DivorceCertificate.pdf';

    $issuedOn = \App\Services\CertificateVerifier::issuedOn($record);
    $verifyUrl = \App\Services\CertificateVerifier::url($certType, $record->id);
@endphp
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $titleEn }} | {{ $certNo }}</title>
    @include('certificates.partials.style', ['orientation' => 'landscape', 'divorce' => true])
</head>

<body class="cert-page">

    @include('certificates.partials.actions', ['certNo' => $certNo, 'titleEn' => $titleEn])

    <div class="cert-stage">
        <div class="cert-box">
            <div class="cert-fit">
                <article class="certificate certificate--divorce" data-orientation="landscape" data-filename="{{ $downloadFilename }}">

                    <img class="dv-art" src="{{ asset('assets/certificates/divorce-artwork-landscape.jpg') }}" alt="" aria-hidden="true">

                    {{-- Header: the divider rule and tagline underline are part of the artwork; the official UMSC logo is placed live --}}
                    <img class="dv-logo" src="{{ asset('asset/images/logo.png') }}" alt="Uganda Muslim Supreme Council logo">
                    <div class="dv-org1">Uganda Muslim</div>
                    <div class="dv-org2">Supreme Council</div>
                    <div class="dv-dir">Directorate of Sharia</div>
                    <div class="dv-tag">Unity &bull; Guidance &bull; Service</div>

                    {{-- Ribbon title --}}
                    <h1 class="dv-title"><span>C</span><span class="sm">ertificate</span> <span class="sm">of</span> <span>D</span><span class="sm">ivorce</span></h1>

                    <p class="dv-intro">
                        This is to certify that the marriage between the persons named below<br>
                        has been dissolved in accordance with the Islamic law of divorce (Talaq),<br>
                        under the authority of the Uganda Muslim Supreme Council.
                    </p>

                    {{-- Photographs --}}
                    <div class="dv-photo dv-photo--l">
                        <div class="dv-photo__in">
                            @if ($application->groom_photo_path)
                                <img src="{{ asset('storage/' . $application->groom_photo_path) }}" alt="Husband">
                            @endif
                        </div>
                    </div>
                    <svg class="dv-pill dv-pill--l" viewBox="0 0 192 39" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">@include('certificates.partials.divorce-pill')</svg>
                    <div class="dv-pt-l">HUSBAND</div>

                    <div class="dv-photo dv-photo--r">
                        <div class="dv-photo__in">
                            @if ($application->bride_photo_path)
                                <img src="{{ asset('storage/' . $application->bride_photo_path) }}" alt="Wife">
                            @endif
                        </div>
                    </div>
                    <svg class="dv-pill dv-pill--r" viewBox="0 0 192 39" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">@include('certificates.partials.divorce-pill')</svg>
                    <div class="dv-pt-r">WIFE</div>

                    {{-- Parties involved (the green pill behind this label is part of the artwork) --}}
                    <div class="dv-pilltxt">Parties Involved</div>

                    <div class="dv-lbl1">Name:</div>
                    <div class="dv-name dv-name--1" data-fit-width="440"><span>{{ $husbandName }}</span></div>

                    <div class="dv-and">and</div>

                    <div class="dv-lbl2">Name:</div>
                    <div class="dv-name dv-name--2" data-fit-width="440"><span>{{ $wifeName }}</span></div>

                    <div class="dv-took">The divorce took effect on this day in accordance with Islamic Sharia.</div>

                    {{-- Footer --}}
                    <div class="dv-doi">Date of Issue:</div>
                    <div class="dv-date">{{ $issuedOn->format('jS F Y') }}</div>

                    <div class="dv-sigrole">Director of Sharia</div>
                    <div class="dv-sigorg">Uganda Muslim Supreme Council</div>

                    {{-- Public verification (scan to check this certificate) --}}
                    <div class="dv-qr" id="qr" data-url="{{ $verifyUrl }}"></div>
                    <div class="dv-ref">{{ $certNo }}</div>

                </article>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/umsc-certificate.js') }}"></script>
</body>

</html>
