<?php

namespace App\Imports;

use App\Models\ClinicalVisit;
use App\Models\Patient;
use App\Models\PatientClinicalProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class PatientsImport
{
    public function __construct(private ?string $authorId = null)
    {
    }

    public function run(string $path): array
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(0);

        $authorId = $this->authorId ?: User::query()->orderBy('created_at')->value('id');
        if (! $authorId) {
            throw new \RuntimeException('No user found to record as author.');
        }

        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $names = $reader->listWorksheetNames($path);

        $all = [];
        foreach ($names as $name) {
            $all[$name] = $this->readSheetRows($reader, $path, $name);
        }

        $summary = [];

        // One transaction: if anything fails, nothing is saved.
        DB::transaction(function () use ($all, $authorId, &$summary) {
            foreach ($all as $name => $rows) {
                $summary[$name] = $this->importSheet($rows, $name, $authorId);
            }
        });

        return $summary;
    }

    /** Reads columns A:G of one sheet, 500 rows at a time, to keep memory low. */
    private function readSheetRows($reader, string $path, string $sheetName): array
    {
        $chunk = 500;
        $rows = [];
        $filter = new ChunkReadFilter();
        $reader->setReadFilter($filter);
        $reader->setLoadSheetsOnly([$sheetName]);

        for ($start = 1; $start <= 20000; $start += $chunk) {
            $filter->setRows($start, $chunk);
            $spreadsheet = $reader->load($path);
            $sheet = $spreadsheet->getSheetByName($sheetName) ?? $spreadsheet->getActiveSheet();
            $part = $sheet->rangeToArray('A' . $start . ':G' . ($start + $chunk - 1), null, true, false, false);
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet, $sheet);

            $hasData = false;
            foreach ($part as $r) {
                foreach ($r as $cell) {
                    if ($cell !== null && trim((string) $cell) !== '') {
                        $hasData = true;
                        break 2;
                    }
                }
            }
            if (! $hasData) {
                break;
            }
            array_push($rows, ...$part);
        }

        return $rows;
    }

    private function importSheet(array $rows, string $sheetName, string $authorId): int
    {
        $blocks = [];
        $current = null;
        $date = null;

        foreach ($rows as $row) {
            $aRaw = $row[0] ?? null;               // date (only on first patient of the day)
            $a = (is_numeric($aRaw) && $aRaw > 20000)
                ? Date::excelToDateTimeObject((float) $aRaw)->format('n/j/Y')
                : trim((string) $aRaw);
            $b = trim((string) ($row[1] ?? ''));   // day sequence, then old number on next row
            $name = trim((string) ($row[2] ?? ''));
            $g = (string) ($row[6] ?? '');          // clinical text

            if ($a !== '') {
                $date = $a;
            }

            if ($name !== '') {
                if ($current) {
                    $blocks[] = $current;
                }
                $current = [
                    'date' => $date,
                    'seq' => $b,
                    'name' => preg_replace('/\s+/u', ' ', $name),
                    'age' => trim((string) ($row[3] ?? '')),
                    'sex' => trim((string) ($row[4] ?? '')),
                    'old_no' => null,
                    'lines' => [$g],
                ];
                continue;
            }

            if ($current) {
                if ($current['old_no'] === null && $b !== '') {
                    $current['old_no'] = $b;
                }
                $current['lines'][] = $g;
            }
        }
        if ($current) {
            $blocks[] = $current;
        }

        foreach ($blocks as $block) {
            $this->importBlock($block, $sheetName, $authorId);
        }

        return count($blocks);
    }

    private function importBlock(array $block, string $sheetName, string $authorId): void
    {
        $d = $this->parseClinical($block['lines']);

        $legacy = 'Imported from old records. Sheet: ' . $sheetName
            . ($block['date'] ? ' | Old date (Ethiopian calendar): ' . $block['date'] : '')
            . ($block['seq'] !== '' ? ' | Day no.: ' . $block['seq'] : '');

        $patient = new Patient();
        $patient->forceFill([
            'id' => strtolower((string) Str::ulid()),
            'full_name' => $block['name'],
            'sex' => $block['sex'] !== '' ? strtoupper(substr($block['sex'], 0, 1)) : null,
            'age' => is_numeric($block['age']) && (int) $block['age'] <= 255 ? (int) $block['age'] : null,
            'preferred_language' => 'en',
            'do_not_message' => false,
            'active' => true,
            'created_by' => 'import',
            'id_no' => $block['old_no'],
            'notes_non_clinical' => $legacy,
        ]);
        $patient->save();

        // If the app did not generate a system_id on save, make one.
        if (empty($patient->system_id)) {
            $patient->system_id = $this->nextSystemId();
            $patient->save();
        }

        if ($d['hx']) {
            $profile = new PatientClinicalProfile();
            $profile->forceFill([
                'id' => strtolower((string) Str::ulid()),
                'patient_id' => $patient->id,
                'medical_history' => $d['hx'],
                'created_by' => $authorId,
            ])->save();
        }

        // Notes: everything that has no dedicated column.
        $notes = [$legacy];
        if ($d['ass']) $notes[] = 'Assessment: ' . $d['ass'];
        if ($d['rx']) $notes[] = 'Rx: ' . $d['rx'];
        if ($d['add']) $notes[] = 'Add: ' . $d['add'];
        if ($d['pd']) $notes[] = 'PD: ' . $d['pd'];
        if ($d['oe']) {
            $notes[] = 'O/E: ' . implode('; ', array_map(fn ($k, $v) => "$k $v", array_keys($d['oe']), $d['oe']));
        }

        [$rSph, $rCyl, $rAxis] = $this->parseRx($d['aid_od']);
        [$lSph, $lCyl, $lAxis] = $this->parseRx($d['aid_os']);

        $visit = new ClinicalVisit();
        $visit->forceFill([
            'id' => strtolower((string) Str::ulid()),
            'patient_id' => $patient->id,
            'author_id' => $authorId,
            'visit_date' => now()->toDateString(), // real date is in notes (Ethiopian calendar)
            'chief_complaint' => $d['cc'],
            'notes' => implode("\n", $notes),
            'right_eye_visual_acuity' => $this->cut($d['va_od'], 32),
            'right_eye_sphere' => $this->cut($rSph, 16),
            'right_eye_cylinder' => $this->cut($rCyl, 16),
            'right_eye_axis' => $this->cut($rAxis, 8),
            'right_eye_intraocular_pressure' => $this->cut($d['tod'], 16),
            'right_eye_findings' => $this->eyeFindings($d['ar_od'], $d['len_od'], $d['aid_od']),
            'left_eye_visual_acuity' => $this->cut($d['va_os'], 32),
            'left_eye_sphere' => $this->cut($lSph, 16),
            'left_eye_cylinder' => $this->cut($lCyl, 16),
            'left_eye_axis' => $this->cut($lAxis, 8),
            'left_eye_intraocular_pressure' => $this->cut($d['tos'], 16),
            'left_eye_findings' => $this->eyeFindings($d['ar_os'], $d['len_os'], $d['aid_os']),
        ])->save();
    }

    /** Splits the column G lines of one patient into fields. */
    private function parseClinical(array $lines): array
    {
        $d = [
            'va_od' => null, 'va_os' => null, 'tod' => null, 'tos' => null,
            'cc' => null, 'hx' => null,
            'ar_od' => null, 'ar_os' => null,
            'len_od' => null, 'len_os' => null,
            'aid_od' => null, 'aid_os' => null,
            'add' => null, 'pd' => null, 'oe' => [],
            'ass' => null, 'rx' => null,
        ];
        $section = null;
        $val = fn ($s) => ($s = trim($s)) === '' ? null : $s;

        foreach ($lines as $raw) {
            $line = trim(preg_replace('/\s+/u', ' ', $raw));
            if ($line === '') continue;

            if (preg_match('/^VOD\s*=\s*(.*)$/i', $line, $m)) { $d['va_od'] = $val($m[1]); $section = 'va'; continue; }
            if (preg_match('/^TOD\s*:\s*(.*?)\s*TOS\s*:\s*(.*)$/i', $line, $m)) { $d['tod'] = $val($m[1]); $d['tos'] = $val($m[2]); continue; }
            if (preg_match('/^C\/C\s*:\s*(.*)$/i', $line, $m)) { $d['cc'] = $val($m[1]); continue; }
            if (preg_match('/^Hx of HPR or DM\s*(.*)$/i', $line, $m)) { $d['hx'] = $val($m[1]); continue; }
            if (preg_match('/^AR\s+OD\s*=\s*(.*)$/i', $line, $m)) { $d['ar_od'] = $val($m[1]); $section = 'ar'; continue; }
            if (preg_match('/^Lensometer\s+OD\s*=\s*(.*)$/i', $line, $m)) { $d['len_od'] = $val($m[1]); $section = 'len'; continue; }
            if (preg_match('/^Aided VA\s+OD\s*=\s*(.*)$/i', $line, $m)) { $d['aid_od'] = $val($m[1]); $section = 'aid'; continue; }
            if (preg_match('/^OS\s*=\s*(.*)$/i', $line, $m)) {
                $key = ['va' => 'va_os', 'ar' => 'ar_os', 'len' => 'len_os', 'aid' => 'aid_os'][$section] ?? null;
                if ($key) $d[$key] = $val($m[1]);
                continue;
            }
            if (preg_match('/^Add\s*=\s*(.*)$/i', $line, $m)) { $d['add'] = $val($m[1]); continue; }
            if (preg_match('/^PD\s*=\s*(.*)$/i', $line, $m)) { $d['pd'] = $val($m[1]); continue; }
            if (preg_match('/^O\/E\s*-?\s*Lids\s*:\s*(.*)$/i', $line, $m)) { if ($val($m[1])) $d['oe']['Lids:'] = $val($m[1]); continue; }
            if (preg_match('/^(Conjunctiva|Cornea|Pupil|Fundus)\s*[:=]?\s*(.*)$/i', $line, $m)) { if ($val($m[2])) $d['oe'][$m[1] . ':'] = $val($m[2]); continue; }
            if (preg_match('/^(AC|Lens)\s*=\s*(.*)$/i', $line, $m)) { if ($val($m[2])) $d['oe'][$m[1] . ':'] = $val($m[2]); continue; }
            if (preg_match('/^Ass\s*:\s*(.*)$/i', $line, $m)) { $d['ass'] = $val($m[1]); continue; }
            if (preg_match('/^RX\s*:\s*(.*)$/i', $line, $m)) { $d['rx'] = $val($m[1]); continue; }
        }

        return $d;
    }

    /** Best-effort sphere / cylinder / axis from text like "P/-0.75 *90=6/6". */
    private function parseRx(?string $text): array
    {
        if (! $text) return [null, null, null];

        $s = preg_replace('/(?<![A-Za-z])[oO](?=\.\d)/', '0', $text); // "-o.50" -> "-0.50"
        $s = trim(explode('=', $s)[0]);                                  // drop "=6/6"

        if (preg_match('/^(P|PL|PLANO|[+-]?\d*\.?\d+)\s*(?:\/|X)\s*([+-]?\d*\.?\d+)\s*[*X]\s*(\d{1,3})$/i', $s, $m)) {
            $sph = preg_match('/^P/i', $m[1]) ? 'Plano' : $m[1];
            return [$sph, $m[2], $m[3]];
        }
        if (preg_match('/^([+-]?\d*\.?\d+)\s*(?:DS|D)?$/i', $s, $m)) {
            return [$m[1], null, null];
        }

        return [null, null, null]; // couldn't parse; raw text is still kept in findings
    }

    private function eyeFindings(?string $ar, ?string $lens, ?string $aided): ?string
    {
        $parts = [];
        if ($ar) $parts[] = 'AR: ' . $ar;
        if ($lens) $parts[] = 'Lensometer: ' . $lens;
        if ($aided) $parts[] = 'Aided VA: ' . $aided;

        return $parts ? implode("\n", $parts) : null;
    }

    private function cut(?string $v, int $max): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    private function nextSystemId(): string
    {
        do {
            $id = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (Patient::where('system_id', $id)->exists());

        return $id;
    }
}
