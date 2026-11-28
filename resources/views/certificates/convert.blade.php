@extends('certificates.layout')

@php
    $record = $application;
    $certType = 'convert';
    $titleEn = 'Certificate of Acceptance of Islam';
    $titleAr = 'شهادة اعتناق الإسلام';
    $former = trim((string) ($application->former_names ?? ''));
    $newName = trim((string) ($application->new_names ?: $former));
    $downloadFilename = ($newName !== '' ? preg_replace('/[^\p{L}\p{N}_-]+/u', '_', $newName) : 'convert') . '_ConvertCertificate.pdf';
    $gender = $application->gender ?? null;
    $pronoun = $gender === 'female' ? 'her' : ($gender === 'male' ? 'him' : 'them');
    $onDate = $application->conversion_date ?? $application->created_at ?? null;
    $place = $application->conversion_place ?: 'Kampala, Uganda';
    $masjid = $application->mosque_name ?: '—';
@endphp

@section('body')
    <div class="cert-verse">
        <div class="cert-verse__ar" lang="ar" dir="rtl">وَمَن يَبْتَغِ غَيْرَ الْإِسْلَامِ دِينًا</div>
        <div class="cert-verse__en">&ldquo;And whoever seeks a religion other than Islam, it will never be accepted from him, and he will be in the Hereafter among the losers.&rdquo; Surah Al-Imran 3:85</div>
    </div>

    <div class="cert-parties">
        <div class="cert-party">
            <div class="cert-photo {{ ($application->photo_path ?? null) ? '' : 'is-empty' }}">
                @if ($application->photo_path ?? null)
                    <img src="{{ asset('storage/' . $application->photo_path) }}" alt="{{ $newName }}">
                @endif
            </div>
            <div class="cert-party__text">
                <div class="cert-party__role">This is to certify that</div>
                <div class="cert-party__name">{{ $newName }}</div>
                @if ($former !== '' && $former !== $newName)
                    <div class="cert-party__role">Formerly {{ $former }}</div>
                @endif
            </div>
        </div>
    </div>

    <p class="cert-statement">
        has sincerely embraced Islam by pronouncing the testimony of faith (the shahada) before witnesses, and has been
        accepted into the Ummah of Prophet Muhammad <span style="font-family: var(--c-arabic);">ﷺ</span>. The conversion has
        been entered in the register of the Directorate of Sharia of the Uganda Muslim Supreme Council.
    </p>

    <dl class="cert-ledger">
        <div><dt>Date of the shahada</dt><dd>{{ $onDate ? \Carbon\Carbon::parse($onDate)->format('j F Y') : '—' }}</dd></div>
        <div><dt>Place</dt><dd>{{ $place }}</dd></div>
        <div><dt>Masjid</dt><dd>{{ $masjid }}</dd></div>
        <div><dt>Officiating Imam</dt><dd>{{ $application->imam_name ?: '—' }}</dd></div>
        <div><dt>District</dt><dd>{{ $application->officer_district ?? '—' }}</dd></div>
        <div><dt>Region</dt><dd>{{ $application->officer_region ?? '—' }}</dd></div>
    </dl>

    <p class="cert-dua">
        May Allah <span style="font-family: var(--c-arabic);">ﷻ</span> strengthen {{ $pronoun }} in faith, grant
        {{ $pronoun }} knowledge and righteous deeds, and make {{ $pronoun }} a source of goodness in this world
        and the Hereafter. Ameen.
    </p>
@endsection
