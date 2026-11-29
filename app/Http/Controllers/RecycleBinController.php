<?php

namespace App\Http\Controllers;

use App\Models\ConsultancyApplication;
use App\Models\ConvertApplication;
use App\Models\DivorceApplication;
use App\Models\GuardianshipApplication;
use App\Models\InheritanceApplication;
use App\Models\NikkahApplication;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\ConsultancyRecordEraser;
use App\Services\ConvertRecordEraser;
use App\Services\DivorceRecordEraser;
use App\Services\GuardianshipRecordEraser;
use App\Services\InheritanceRecordEraser;
use App\Services\NikahRecordEraser;
use Illuminate\Http\Request;

/**
 * One recycle bin for every service that supports soft delete.
 *
 * The officer switches category (Nikah, Divorce, Inheritance, Converts, Guardianship, Consultancy) on the page and
 * the list changes; restore and permanent erase still go through each
 * service's own routes and eraser, so nothing about how records are removed
 * or protected has changed. Only categories the officer holds the
 * `<service>.delete` permission for are offered.
 */
class RecycleBinController extends Controller
{
    private const CATEGORIES = [
        'nikah' => [
            'model' => NikkahApplication::class, 'eraser' => NikahRecordEraser::class,
            'label' => 'Nikah', 'icon' => 'bx-heart', 'color' => '#136a3b', 'subject' => 'Groom & bride',
        ],
        'divorce' => [
            'model' => DivorceApplication::class, 'eraser' => DivorceRecordEraser::class,
            'label' => 'Divorce', 'icon' => 'bx-unlink', 'color' => '#a8870a', 'subject' => 'Husband & wife',
        ],
        'inheritance' => [
            'model' => InheritanceApplication::class, 'eraser' => InheritanceRecordEraser::class,
            'label' => 'Inheritance', 'icon' => 'bx-pie-chart-alt', 'color' => '#2f7fa3', 'subject' => 'Deceased',
        ],
        'convert' => [
            'model' => ConvertApplication::class, 'eraser' => ConvertRecordEraser::class,
            'label' => 'Converts', 'icon' => 'bx-user-plus', 'color' => '#136a3b', 'subject' => 'Convert',
        ],
        'guardianship' => [
            'model' => GuardianshipApplication::class, 'eraser' => GuardianshipRecordEraser::class,
            'label' => 'Guardianship', 'icon' => 'bx-shield-quarter', 'color' => '#8a5a9e', 'subject' => 'Ward & guardian',
        ],
        'consultancy' => [
            'model' => ConsultancyApplication::class, 'eraser' => ConsultancyRecordEraser::class,
            'label' => 'Consultancy', 'icon' => 'bx-conversation', 'color' => '#5d6b62', 'subject' => 'Applicant & subject',
        ],
    ];

    public function index(Request $request)
    {
        $allowed = [];
        foreach (self::CATEGORIES as $key => $def) {
            if (AccessControl::can("{$key}.delete")) {
                $allowed[$key] = $def;
            }
        }

        abort_if(empty($allowed), 403, 'You do not have access to any recycle bin.');

        $category = (string) $request->query('category', '');
        if (!isset($allowed[$category])) {
            $category = array_key_first($allowed);
        }

        $def = $allowed[$category];

        // Counter for every category tab, so the officer can see where deleted records are waiting.
        $tabs = [];
        foreach ($allowed as $key => $d) {
            $tabs[$key] = [
                'label' => $d['label'], 'icon' => $d['icon'], 'color' => $d['color'],
                'count' => AccessControl::scopeApplications($d['model']::onlyTrashed())->count(),
            ];
        }

        $q = trim((string) $request->query('q', ''));
        $query = AccessControl::scopeApplications($def['model']::onlyTrashed());

        foreach (preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%' . addcslashes($word, '%_\\') . '%';
            $columns = match ($category) {
                'inheritance' => ['application_id', 'deceased_name'],
                'convert' => ['application_id', 'former_names', 'new_names'],
                'guardianship' => ['application_id', 'ward_name', 'guardian_name'],
                'consultancy' => ['application_id', 'applicant_name', 'subject', 'applicant_phone'],
                default => ['application_id', 'groom_given_name', 'groom_surname', 'bride_given_name', 'bride_surname'],
            };
            $query->where(function ($w) use ($columns, $like) {
                foreach ($columns as $column) {
                    $w->orWhere($column, 'like', $like);
                }
            });
        }

        $applications = $query->orderByDesc('deleted_at')->paginate(15)->withQueryString();

        $removers = User::whereIn('id', $applications->pluck('deleted_by')->filter()->unique())
            ->get()
            ->keyBy('id');

        $retentionDays = $def['eraser']::RETENTION_DAYS;

        $rows = $applications->getCollection()->map(function ($a) use ($category, $removers, $retentionDays) {
            if ($category === 'inheritance') {
                $subject = trim((string) $a->deceased_name) ?: 'Name not recorded';
                $detail = $a->total_estate_value ? 'Estate UGX ' . number_format($a->total_estate_value) : null;
            } elseif ($category === 'convert') {
                $subject = trim((string) ($a->new_names ?: $a->former_names)) ?: 'Name not recorded';
                $detail = $a->new_names && $a->former_names ? 'Formerly ' . trim($a->former_names) : null;
            } elseif ($category === 'consultancy') {
                $subject = trim((string) $a->applicant_name) ?: 'Name not recorded';
                $detail = $a->subject ? \Illuminate\Support\Str::limit((string) $a->subject, 70) : null;
            } elseif ($category === 'guardianship') {
                $subject = trim((string) $a->ward_name) ?: 'Name not recorded';
                $detail = $a->guardian_name ? 'Guardian: ' . $a->guardian_name : null;
            } else {
                $groom = trim($a->groom_given_name . ' ' . $a->groom_surname);
                $bride = trim($a->bride_given_name . ' ' . $a->bride_surname);
                $subject = ($groom ?: '—') . ' & ' . ($bride ?: '—');
                $detail = null;
            }

            return [
                'id' => $a->id,
                'ref' => $a->application_id,
                'subject' => $subject,
                'detail' => $detail,
                'status' => ucfirst($a->status === 'submitted' ? 'pending' : (string) $a->status),
                'deleted_at' => $a->deleted_at,
                'by' => $removers[$a->deleted_by]->full_name ?? null,
                'days_left' => max(0, $retentionDays - (int) $a->deleted_at->diffInDays(now())),
                'reason' => $a->deletion_reason ?: 'None given',
            ];
        });

        return view('recycle-bin.index', [
            'category' => $category,
            'def' => $def,
            'tabs' => $tabs,
            'rows' => $rows,
            'applications' => $applications,
            'q' => $q,
            'retentionDays' => $retentionDays,
            'canPurge' => AccessControl::hasFullAccess(),
            'total' => array_sum(array_column($tabs, 'count')),
        ]);
    }
}
