<?php

declare(strict_types=1);

namespace App\Support\Reporting;

use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\MessageTask;
use App\Models\Patient;
use App\Models\Sale;
use App\Support\ClinicTime;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Support\Collection;

/**
 * Builds the data behind the CMS reports (OWNER only).
 *
 * Every report is scoped to a clinic-local date range and is either a
 * *summary* (headline figures) or *detailed* (row-by-row tables). Clinical
 * data is never read here — reports draw only on non-clinical, aggregate
 * surfaces (sales, patients, appointments, messages, feedback), honouring the
 * isolation rule for the clinical module.
 *
 * Labels are emitted as finished strings (English, via i18n keys) so the PDF
 * renderer stays free of translation concerns.
 */
final class Reports
{
    public const SECTIONS = ['overview', 'sales', 'patients', 'appointments', 'messages'];

    public const TYPES = ['summary', 'detailed'];

    private const DEFAULT_LOCALE = 'en';

    /** @return array{fromKey: string, toKey: string, fromUtc: string, toUtc: string, tz: string} */
    public static function resolveRange(array $filters): array
    {
        $tz = Settings::timezone();
        $todayKey = ClinicTime::clinicDateKey(ClinicTime::nowUtc(), $tz);

        $fromRaw = trim((string) ($filters['dateFrom'] ?? ''));
        $fromKey = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromRaw) === 1
            ? $fromRaw
            : sprintf('%s-%s-01', substr($todayKey, 0, 4), substr($todayKey, 5, 2));

        $toRaw = trim((string) ($filters['dateTo'] ?? ''));
        $toKey = preg_match('/^\d{4}-\d{2}-\d{2}$/', $toRaw) === 1 ? $toRaw : $todayKey;

        if ($toKey < $fromKey) {
            [$fromKey, $toKey] = [$toKey, $fromKey];
        }

        return [
            'fromKey' => $fromKey,
            'toKey' => $toKey,
            'fromUtc' => ClinicTime::startOfDay($fromKey, $tz)->format('Y-m-d H:i:s'),
            'toUtc' => ClinicTime::endOfDay($toKey, $tz)->format('Y-m-d H:i:s'),
            'tz' => $tz,
        ];
    }

    public static function normalizeSection(?string $value): string
    {
        return in_array($value, self::SECTIONS, true) ? (string) $value : 'overview';
    }

    public static function normalizeType(?string $value): string
    {
        return in_array($value, self::TYPES, true) ? (string) $value : 'summary';
    }

    /**
     * @param  array{dateFrom?: string, dateTo?: string, section?: string, type?: string}  $filters
     * @return array{section: string, type: string, title: string, period: string, summary: list<array{label: string, value: string}>, tables: list<array{title: string, columns: list<string>, weights: list<int>, rows: list<list<string>>}>}
     */
    public static function build(array $filters): array
    {
        $range = self::resolveRange($filters);
        $section = self::normalizeSection($filters['section'] ?? null);
        $type = self::normalizeType($filters['type'] ?? null);

        // The overview is summary-only; a detailed request falls back to summary.
        $effectiveType = ($section === 'overview' && $type === 'detailed') ? 'summary' : $type;

        $summary = [];
        $tables = [];

        switch ($section) {
            case 'sales':
                [$summary, $tables] = self::sales($range, $effectiveType);
                break;
            case 'patients':
                [$summary, $tables] = self::patients($range, $effectiveType);
                break;
            case 'appointments':
                [$summary, $tables] = self::appointments($range, $effectiveType);
                break;
            case 'messages':
                [$summary, $tables] = self::messages($range, $effectiveType);
                break;
            default:
                $summary = self::overview($range);
                break;
        }

        return [
            'section' => $section,
            'type' => $effectiveType,
            'title' => self::label('reports.title'.ucfirst($section)),
            'period' => $range['fromKey'].' → '.$range['toKey'],
            'summary' => $summary,
            'tables' => $tables,
        ];
    }

    /** @return list<array{label: string, value: string}> */
    private static function overview(array $range): array
    {
        $sales = self::salesInRange($range);
        $confirmed = $sales->filter(static fn (Sale $s): bool => (string) $s->status === Sale::STATUS_CONFIRMED);
        $newPatients = Patient::query()->where('created_at', '>=', $range['fromUtc'])->where('created_at', '<', $range['toUtc'])->count();
        $appointments = self::appointmentsInRange($range);
        $completed = $appointments->filter(static fn (Appointment $a): bool => (string) $a->status === Appointment::STATUS_COMPLETED)->count();
        $sent = MessageTask::query()->where('due_at', '>=', $range['fromUtc'])->where('due_at', '<', $range['toUtc'])->where('status', MessageTask::STATUS_SENT)->count();
        $feedback = Feedback::query()->where('created_at', '>=', $range['fromUtc'])->where('created_at', '<', $range['toUtc'])->get();

        return [
            self::row('reports.summary.confirmedRevenue', self::money($confirmed->sum('total'))),
            self::row('reports.summary.salesCount', (string) $sales->count()),
            self::row('reports.summary.newPatients', (string) $newPatients),
            self::row('reports.summary.appointmentsCompleted', $completed.' / '.$appointments->count()),
            self::row('reports.summary.messagesSent', (string) $sent),
            self::row('reports.summary.feedbackCount', (string) $feedback->count()),
            self::row('reports.summary.feedbackAverage', $feedback->count() > 0 ? Money::averageMoney((string) $feedback->avg('rating'), $feedback->count()) : '—'),
        ];
    }

    /** @return array{0: list<array{label: string, value: string}>, 1: list<array{title: string, columns: list<string>, weights: list<int>, rows: list<list<string>>}>} */
    private static function sales(array $range, string $type): array
    {
        $sales = self::salesInRange($range);
        $confirmed = $sales->filter(static fn (Sale $s): bool => (string) $s->status === Sale::STATUS_CONFIRMED);
        $voided = $sales->filter(static fn (Sale $s): bool => (string) $s->status === Sale::STATUS_VOIDED);
        $draft = $sales->filter(static fn (Sale $s): bool => (string) $s->status === Sale::STATUS_DRAFT);

        $summary = [
            self::row('reports.summary.salesCount', (string) $sales->count()),
            self::row('reports.summary.confirmedCount', (string) $confirmed->count()),
            self::row('reports.summary.confirmedRevenue', self::money($confirmed->sum('total'))),
            self::row('reports.summary.voidedCount', (string) $voided->count()),
            self::row('reports.summary.voidedTotal', self::money($voided->sum('total'))),
            self::row('reports.summary.draftCount', (string) $draft->count()),
        ];

        $tables = $type === 'detailed'
            ? [[
                'title' => self::label('reports.table.sales'),
                'columns' => [
                    self::label('reports.col.receipt'),
                    self::label('reports.col.date'),
                    self::label('reports.col.patient'),
                    self::label('reports.col.doctor'),
                    self::label('reports.col.status'),
                    self::label('reports.col.total'),
                ],
                'weights' => [2, 2, 3, 3, 2, 2],
                'rows' => $sales->map(static fn (Sale $s): array => [
                    (string) $s->receipt_number,
                    self::date($s->sale_date, $range['tz']),
                    (string) ($s->patient?->full_name ?? ''),
                    (string) ($s->doctor?->full_name ?? ''),
                    self::status('reports.status.'.strtolower((string) $s->status)),
                    self::money($s->total),
                ])->all(),
            ]]
            : [];

        return [$summary, $tables];
    }

    /** @return array{0: list<array{label: string, value: string}>, 1: list<array{title: string, columns: list<string>, weights: list<int>, rows: list<list<string>>}>} */
    private static function patients(array $range, string $type): array
    {
        $active = Patient::query()->where('active', true)->count();
        $total = Patient::query()->count();
        $new = Patient::query()
            ->where('created_at', '>=', $range['fromUtc'])
            ->where('created_at', '<', $range['toUtc'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $summary = [
            self::row('reports.summary.patientsTotal', (string) $total),
            self::row('reports.summary.patientsActive', (string) $active),
            self::row('reports.summary.patientsInactive', (string) ($total - $active)),
            self::row('reports.summary.newPatients', (string) $new->count()),
        ];

        $tables = $type === 'detailed'
            ? [[
                'title' => self::label('reports.table.patients'),
                'columns' => [
                    self::label('reports.col.systemId'),
                    self::label('reports.col.name'),
                    self::label('reports.col.sex'),
                    self::label('reports.col.age'),
                    self::label('reports.col.registered'),
                ],
                'weights' => [2, 4, 2, 2, 3],
                'rows' => $new->map(static fn (Patient $p): array => [
                    (string) ($p->system_id ?? ''),
                    (string) $p->full_name,
                    (string) ($p->sex ?? ''),
                    self::age($p),
                    self::date($p->created_at, $range['tz']),
                ])->all(),
            ]]
            : [];

        return [$summary, $tables];
    }

    /** @return array{0: list<array{label: string, value: string}>, 1: list<array{title: string, columns: list<string>, weights: list<int>, rows: list<list<string>>}>} */
    private static function appointments(array $range, string $type): array
    {
        $appointments = self::appointmentsInRange($range);

        $summary = [
            self::row('reports.summary.appointmentsTotal', (string) $appointments->count()),
            self::row('reports.summary.appointmentsScheduled', (string) self::countStatus($appointments, Appointment::STATUS_SCHEDULED)),
            self::row('reports.summary.appointmentsConfirmed', (string) self::countStatus($appointments, Appointment::STATUS_CONFIRMED)),
            self::row('reports.summary.appointmentsCompleted', (string) self::countStatus($appointments, Appointment::STATUS_COMPLETED)),
            self::row('reports.summary.appointmentsNoShow', (string) self::countStatus($appointments, Appointment::STATUS_NO_SHOW)),
            self::row('reports.summary.appointmentsCancelled', (string) self::countStatus($appointments, Appointment::STATUS_CANCELLED)),
        ];

        $tables = $type === 'detailed'
            ? [[
                'title' => self::label('reports.table.appointments'),
                'columns' => [
                    self::label('reports.col.date'),
                    self::label('reports.col.patient'),
                    self::label('reports.col.doctor'),
                    self::label('reports.col.service'),
                    self::label('reports.col.status'),
                ],
                'weights' => [3, 3, 3, 3, 2],
                'rows' => $appointments->map(static fn (Appointment $a): array => [
                    self::date($a->starts_at, $range['tz']),
                    (string) ($a->patient?->full_name ?? ''),
                    (string) ($a->doctor?->full_name ?? ''),
                    (string) ($a->service?->name ?? ''),
                    self::status('reports.status.'.strtolower((string) $a->status)),
                ])->all(),
            ]]
            : [];

        return [$summary, $tables];
    }

    /** @return array{0: list<array{label: string, value: string}>, 1: list<array{title: string, columns: list<string>, weights: list<int>, rows: list<list<string>>}>} */
    private static function messages(array $range, string $type): array
    {
        $tasks = MessageTask::query()
            ->with('patient:id,full_name')
            ->where('due_at', '>=', $range['fromUtc'])
            ->where('due_at', '<', $range['toUtc'])
            ->orderBy('due_at')
            ->get();

        $summary = [
            self::row('reports.summary.messagesTotal', (string) $tasks->count()),
            self::row('reports.summary.messagesPending', (string) self::countStatus($tasks, MessageTask::STATUS_PENDING)),
            self::row('reports.summary.messagesOpened', (string) self::countStatus($tasks, MessageTask::STATUS_OPENED)),
            self::row('reports.summary.messagesSent', (string) self::countStatus($tasks, MessageTask::STATUS_SENT)),
            self::row('reports.summary.messagesSkipped', (string) self::countStatus($tasks, MessageTask::STATUS_SKIPPED)),
            self::row('reports.summary.messagesExpired', (string) self::countStatus($tasks, MessageTask::STATUS_EXPIRED)),
            self::row('reports.summary.messagesCancelled', (string) self::countStatus($tasks, MessageTask::STATUS_CANCELLED)),
            self::row('reports.summary.messagesBlocked', (string) self::countStatus($tasks, MessageTask::STATUS_BLOCKED)),
        ];

        $tables = $type === 'detailed'
            ? [[
                'title' => self::label('reports.table.messages'),
                'columns' => [
                    self::label('reports.col.due'),
                    self::label('reports.col.patient'),
                    self::label('reports.col.template'),
                    self::label('reports.col.status'),
                ],
                'weights' => [3, 4, 3, 2],
                'rows' => $tasks->map(static fn (MessageTask $t): array => [
                    self::date($t->due_at, $range['tz']),
                    (string) ($t->patient?->full_name ?? ''),
                    (string) ($t->template_key ?? ''),
                    self::status('reports.status.'.strtolower((string) $t->status)),
                ])->all(),
            ]]
            : [];

        return [$summary, $tables];
    }

    /** @return Collection<int, Sale> */
    private static function salesInRange(array $range): Collection
    {
        return Sale::query()
            ->with(['patient:id,full_name', 'doctor:id,full_name'])
            ->where('sale_date', '>=', $range['fromUtc'])
            ->where('sale_date', '<', $range['toUtc'])
            ->orderBy('sale_date')
            ->get();
    }

    /** @return Collection<int, Appointment> */
    private static function appointmentsInRange(array $range): Collection
    {
        return Appointment::query()
            ->with(['patient:id,full_name', 'doctor:id,full_name', 'service:id,name'])
            ->where('starts_at', '>=', $range['fromUtc'])
            ->where('starts_at', '<', $range['toUtc'])
            ->orderBy('starts_at')
            ->get();
    }

    /** @param Collection<int, object> $items */
    private static function countStatus(Collection $items, string $status): int
    {
        return $items->filter(static fn (object $i): bool => (string) $i->status === $status)->count();
    }

    /** @return array{label: string, value: string} */
    private static function row(string $labelKey, string $value): array
    {
        return ['label' => self::label($labelKey), 'value' => $value];
    }

    private static function label(string $key, array $replace = []): string
    {
        return __($key, $replace, self::DEFAULT_LOCALE);
    }

    private static function status(string $key): string
    {
        return self::label($key);
    }

    private static function money(int|float|string $value): string
    {
        return Money::formatMoney($value, Settings::currency());
    }

    private static function date(mixed $value, string $tz): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return ClinicTime::formatInTz($value, $tz, ['dateStyle' => 'medium'], 'en-GB');
    }

    private static function age(Patient $patient): string
    {
        if ($patient->age !== null && (int) $patient->age > 0) {
            return (string) $patient->age;
        }

        if ($patient->age_months !== null) {
            return self::label('reports.ageMonths', ['count' => (int) $patient->age_months]);
        }

        return '';
    }
}
