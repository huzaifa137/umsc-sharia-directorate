<?php

namespace App\Services;

use App\Http\Controllers\CertificateController;
use App\Models\ConsultancyApplication;
use App\Models\RecordTombstone;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Public certificate verification.
 *
 * Every printed certificate carries a QR code that opens
 * /certificates/verify/{type}/{id}?c={code}. The code is an HMAC of the
 * certificate type and id, keyed with the application key, so a person who
 * only knows a record id cannot forge a link that shows as "verified".
 *
 * The public page never prints full names: parties are masked, and nothing
 * else about the record leaves the building.
 */
class CertificateVerifier
{
    public const CONSULTANCY = 'consultancy';

    /** Statuses at which each type counts as an issued certificate. */
    private const CONSULTANCY_ISSUED = ['approved', 'accomplished'];

    public static function types(): array
    {
        return array_merge(array_keys(CertificateController::registry()), [self::CONSULTANCY]);
    }

    public static function code(string $type, $id): string
    {
        $hash = strtoupper(substr(hash_hmac('sha256', $type . '|' . $id, (string) config('app.key')), 0, 8));

        return substr($hash, 0, 4) . '-' . substr($hash, 4, 4);
    }

    public static function url(string $type, $id): string
    {
        return url('/certificates/verify/' . $type . '/' . $id . '?c=' . self::code($type, $id));
    }

    public static function codeMatches(string $type, $id, ?string $given): bool
    {
        $given = strtoupper(trim((string) $given));

        return $given !== '' && hash_equals(self::code($type, $id), $given);
    }

    /**
     * The date printed as "Date of issue". Prefers the date the record was
     * signed or concluded, and only falls back to when it was last saved, so
     * reprinting a certificate next year does not change what it says.
     */
    public static function issuedOn($record): Carbon
    {
        foreach (['approved_at', 'signed_at', 'conversion_date', 'guardianship_date', 'updated_at', 'created_at'] as $field) {
            $value = $record->{$field} ?? null;
            if ($value) {
                return Carbon::parse($value);
            }
        }

        return Carbon::now();
    }

    /** "Aisha Namutebi" becomes "A••• N•••". */
    public static function maskName(?string $name): string
    {
        $words = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_map(
            fn ($w) => mb_substr($w, 0, 1) . '•••',
            array_slice($words, 0, 6)
        ));
    }

    /** Short names used on the public page. */
    public static function shortLabel(string $type): string
    {
        return [
            'nikah' => 'Nikah',
            'divorce' => 'Divorce',
            'inheritance' => 'Inheritance',
            'guardianship' => 'Guardianship',
            'convert' => 'Convert',
            'consultancy' => 'Consultation',
        ][$type] ?? ucfirst($type);
    }

    /**
     * Tidy what a person typed or pasted: case, spaces, odd dashes, and a
     * missing hyphen in Nikah references ("NKUMSC..." becomes "NK-UMSC...").
     */
    public static function normalizeReference(?string $input): string
    {
        $ref = strtoupper(trim((string) $input));
        $ref = preg_replace('/[\x{2010}-\x{2015}\x{2212}_]/u', '-', $ref);
        $ref = preg_replace('/\s+/u', '', $ref);

        if (preg_match('/^NKUMSC(\d+)$/', $ref, $m)) {
            $ref = 'NK-UMSC' . $m[1];
        }

        return $ref;
    }

    /**
     * If the reference is clearly malformed for the chosen type, say how.
     * Only Nikah references have a fixed, known shape:
     * NK-UMSC + ddmmyy + 7 digits (13 digits in total).
     */
    public static function formatHint(string $type, string $reference): ?string
    {
        if ($type !== 'nikah' || $reference === '') {
            return null;
        }

        if (preg_match('/^NK-UMSC\d{13}$/', $reference)) {
            return null;
        }

        if (! str_starts_with($reference, 'NK-UMSC')) {
            return 'Nikah references begin with NK-UMSC. Check the first characters on the certificate.';
        }

        $digits = strlen(preg_replace('/\D/', '', substr($reference, 7)));

        return $digits === 13
            ? 'Nikah references contain only digits after NK-UMSC. Check for a letter typed in place of a number (O for 0, I for 1).'
            : 'A Nikah reference is NK-UMSC followed by 13 digits (the date, then 7 more). What you entered has ' . $digits . ' digits, so a character may be missing or extra.';
    }

    /** A query on the type's model that still sees records in the recycle bin. */
    private static function query(string $model)
    {
        $query = $model::query();

        return in_array(SoftDeletes::class, class_uses_recursive($model), true)
            ? $query->withTrashed()
            : $query;
    }

    private static function modelFor(string $type): ?string
    {
        return $type === self::CONSULTANCY
            ? ConsultancyApplication::class
            : (CertificateController::registry()[$type]['model'] ?? null);
    }

    /**
     * Look a record up. Returns null when no such record exists, otherwise an
     * array describing it. `issued` is true only for a live record at a
     * certificate-eligible status; `removed` is true for a record in the
     * recycle bin, whatever its status was.
     */
    public static function find(string $type, int $id): ?array
    {
        $model = self::modelFor($type);
        if (! $model) {
            return null;
        }

        $record = self::query($model)->find($id);
        if (! $record) {
            return null;
        }

        if ($type === self::CONSULTANCY) {
            $issuedStatuses = self::CONSULTANCY_ISSUED;
            $label = 'Consultation';
            $parties = [self::maskName($record->applicant_name)];
        } else {
            $module = CertificateController::registry()[$type];
            $issuedStatuses = $module['completed_status'];
            $label = $module['label'];

            $parties = [];
            if (in_array($type, ['nikah', 'divorce'], true)) {
                $parties = [
                    self::maskName(trim($record->groom_given_name . ' ' . $record->groom_surname)),
                    self::maskName(trim($record->bride_given_name . ' ' . $record->bride_surname)),
                ];
            } elseif ($type === 'inheritance') {
                $parties = [self::maskName($record->deceased_name)];
            } elseif ($type === 'guardianship') {
                $parties = [self::maskName($record->ward_name)];
            } elseif ($type === 'convert') {
                $parties = [self::maskName($record->new_names ?: $record->former_names)];
            }
        }

        $status = (string) $record->status;
        $removed = method_exists($record, 'trashed') && $record->trashed();
        $issued = ! $removed && in_array($status, $issuedStatuses, true);
        $rejected = ! $removed && $status === 'rejected';

        $decidedOn = null;
        if ($issued) {
            $decidedOn = self::issuedOn($record);
        } elseif ($rejected) {
            $decidedOn = Carbon::parse($record->rejected_at ?? $record->updated_at ?? $record->created_at ?? now());
        }

        return [
            'type' => $type,
            'label' => $label,
            'record' => $record,
            'reference' => $record->application_id ?? ($type === self::CONSULTANCY ? ('UMSC-' . $record->id) : ('UMSC-' . strtoupper($type) . '-' . $record->id)),
            'status' => $status,
            'issued' => $issued,
            'rejected' => $rejected,
            'removed' => $removed,
            'removed_on' => $removed && $record->deleted_at ? Carbon::parse($record->deleted_at) : null,
            // Nothing identifying is shown for a record that has been removed.
            'parties' => $removed ? [] : $parties,
            'place' => $removed ? null : ($record->officer_district ?? null),
            'office' => $removed ? null : self::office($record),
            'submitted_on' => $record->created_at ? Carbon::parse($record->created_at) : null,
            'decided_on' => $decidedOn,
            'on' => self::issuedOn($record),
        ];
    }

    /** "Masjid Noor, Kampala": where the person can go to ask about it. */
    private static function office($record): ?string
    {
        $parts = array_filter([
            $record->masjid_name ?? $record->mosque_name ?? null,
            $record->officer_district ?? null,
        ]);

        return $parts ? implode(', ', $parts) : null;
    }

    /** What is left of a record that was permanently erased, if anything. */
    public static function findTombstone(string $type, string $reference): ?array
    {
        $tomb = RecordTombstone::where('module', $type)->where('application_id', $reference)->first();

        if (! $tomb) {
            return null;
        }

        return [
            'type' => $type,
            'label' => $type === self::CONSULTANCY ? 'Consultation' : (CertificateController::registry()[$type]['label'] ?? ucfirst($type)),
            'record' => null,
            'reference' => $tomb->application_id,
            'status' => (string) $tomb->status_at_removal,
            'issued' => false,
            'rejected' => false,
            'removed' => true,
            'removed_on' => $tomb->removed_at ? Carbon::parse($tomb->removed_at) : null,
            'parties' => [],
            'place' => null,
            'office' => null,
            'submitted_on' => null,
            'decided_on' => null,
            'on' => $tomb->removed_at ? Carbon::parse($tomb->removed_at) : Carbon::now(),
        ];
    }

    /** Find a record by the reference number printed on the certificate. */
    public static function findByReference(string $type, string $reference): ?array
    {
        $reference = self::normalizeReference($reference);
        if ($reference === '' || ! in_array($type, self::types(), true)) {
            return null;
        }

        $model = self::modelFor($type);
        $record = $model ? self::query($model)->where('application_id', $reference)->first() : null;

        if ($record) {
            return self::find($type, (int) $record->id);
        }

        return self::findTombstone($type, $reference);
    }

    /** Which other certificate type, if any, owns this reference. Used to say "wrong type selected". */
    public static function otherTypeFor(string $reference, string $exceptType): ?string
    {
        $reference = self::normalizeReference($reference);
        if ($reference === '') {
            return null;
        }

        foreach (self::types() as $type) {
            if ($type === $exceptType) {
                continue;
            }
            $model = self::modelFor($type);
            if ($model && self::query($model)->where('application_id', $reference)->exists()) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Turn a lookup result into everything the public page shows: the
     * verdict, a plain-language explanation, a progress tracker and what the
     * person should do next.
     *
     * $ctx keys: type, reference (as typed), source ('reference' or 'link'),
     * codeGiven, codeMatches, otherType (set when the reference belongs to a
     * different certificate type).
     *
     * Returned `state` is one of: verified, on_record, in_review, rejected,
     * removed, mismatch, not_found.
     */
    public static function assess(?array $result, array $ctx): array
    {
        $type = $ctx['type'] ?? 'nikah';
        $label = self::shortLabel($type);
        $reference = (string) ($ctx['reference'] ?? '');
        $source = $ctx['source'] ?? 'reference';
        $codeGiven = (bool) ($ctx['codeGiven'] ?? false);
        $codeMatches = (bool) ($ctx['codeMatches'] ?? false);

        // A bare id link (no authenticity code) must not reveal applications
        // that are not certificates: ids are guessable, references are not.
        if ($result && $source === 'link' && ! $codeGiven && ! $result['issued']) {
            $result = null;
        }

        if (! $result) {
            $hints = [];
            if ($reference !== '') {
                if (! empty($ctx['otherType'])) {
                    $hints[] = 'This reference belongs to a ' . self::shortLabel($ctx['otherType']) . ' record. Choose "' . self::shortLabel($ctx['otherType']) . '" as the type and check again.';
                }
                if ($format = self::formatHint($type, $reference)) {
                    $hints[] = $format;
                }
                $hints[] = 'Compare every character with the reference printed on the certificate.';
            }

            return [
                'state' => 'not_found',
                'tone' => 'warn',
                'head' => $reference !== '' ? 'No matching record' : 'This link cannot be checked',
                'text' => $reference !== ''
                    ? 'We could not find a ' . $label . ' record with the reference "' . $reference . '".'
                    : 'This link is incomplete, or the record is not available for public checking. Enter the reference number printed on the certificate below.',
                'hints' => $hints,
                'steps' => [],
                'show_details' => false,
                'next' => $reference !== ''
                    ? 'If the reference is correct and still not found, do not rely on the document. Contact the Directorate of Sharia and quote the reference.'
                    : null,
            ];
        }

        $base = ['hints' => [], 'show_details' => false, 'steps' => self::steps($result), 'next' => null];

        if ($codeGiven && ! $codeMatches) {
            return array_merge($base, [
                'state' => 'mismatch',
                'tone' => 'bad',
                'head' => 'Code does not match',
                'text' => 'The authenticity code on this link is wrong. The document may be altered or forged. Do not rely on it.',
                'steps' => [],
                'next' => 'Take the document to the Directorate of Sharia or the office that issued it.',
            ]);
        }

        if ($result['removed']) {
            return array_merge($base, [
                'state' => 'removed',
                'tone' => 'bad',
                'head' => 'Record withdrawn',
                'text' => 'This record was removed from the register'
                    . ($result['removed_on'] ? ' on ' . $result['removed_on']->format('j F Y') : '')
                    . '. Any certificate printed for it is no longer valid. Do not rely on the document you were given.',
                'steps' => [],
                'next' => 'Contact the Directorate of Sharia and quote the reference ' . $result['reference'] . ' if you believe this is a mistake.',
            ]);
        }

        if ($result['issued']) {
            $verified = $codeGiven && $codeMatches;

            return array_merge($base, [
                'state' => $verified ? 'verified' : 'on_record',
                'tone' => $verified ? 'ok' : 'info',
                'head' => $verified ? 'Certificate verified' : 'Certificate on record',
                'text' => $verified
                    ? 'This certificate was issued by the Directorate of Sharia, Uganda Muslim Supreme Council. The authenticity code on its QR link is correct.'
                    : 'A ' . $label . ' certificate with this reference is on record. Compare the details below with the paper copy. For full verification, scan the QR code printed on the certificate.',
                'show_details' => true,
                'next' => $verified ? null : 'Scan the QR code on the certificate itself to confirm it has not been altered.',
            ]);
        }

        if ($result['rejected']) {
            return array_merge($base, [
                'state' => 'rejected',
                'tone' => 'bad',
                'head' => 'Application not approved',
                'text' => 'The Directorate reviewed this ' . $label . ' application and did not approve it, so no certificate was issued. Do not rely on any document you were given as a certificate.',
                'show_details' => true,
                'next' => 'The reason is not shown publicly. Ask'
                    . ($result['office'] ? ' ' . $result['office'] . ' (where it was registered)' : ' the office where it was registered')
                    . ' or the Directorate of Sharia, quoting the reference.',
            ]);
        }

        return array_merge($base, [
            'state' => 'in_review',
            'tone' => 'warn',
            'head' => 'Application in progress',
            'text' => 'This ' . $label . ' application has been received and is waiting for a decision from the Directorate of Sharia. No certificate has been issued yet.',
            'show_details' => true,
            'next' => 'Come back and check again with the same reference. Once approved, this page will show the certificate as issued.'
                . ($result['office'] ? ' Questions can be taken to ' . $result['office'] . '.' : ''),
        ]);
    }

    /** The progress tracker: Received, Under review, Certificate issued (or Not approved). */
    private static function steps(array $r): array
    {
        // A divorce is "finalised" and a certificate "issued"; same stage, clearer words.
        $final = ($r['type'] ?? '') === 'divorce' ? 'Divorce finalised' : 'Certificate issued';
        $steps = [[
            'state' => 'done',
            'label' => 'Application received',
            'note' => 'Registered with the Directorate of Sharia.',
            'date' => $r['submitted_on'] ?? null,
        ]];

        if ($r['issued']) {
            $steps[] = ['state' => 'done', 'label' => 'Reviewed and approved', 'note' => null, 'date' => null];
            $steps[] = ['state' => 'done', 'label' => $final, 'note' => null, 'date' => $r['decided_on']];
        } elseif ($r['rejected']) {
            $steps[] = ['state' => 'done', 'label' => 'Reviewed', 'note' => null, 'date' => null];
            $steps[] = ['state' => 'stopped', 'label' => 'Not approved', 'note' => 'No certificate was issued.', 'date' => $r['decided_on']];
        } else {
            $steps[] = ['state' => 'current', 'label' => 'Under review', 'note' => 'The Directorate is checking the details.', 'date' => null];
            $steps[] = ['state' => 'todo', 'label' => $final, 'note' => 'Shown here once the application is approved.', 'date' => null];
        }

        return $steps;
    }
}
