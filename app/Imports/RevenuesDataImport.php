<?php

namespace App\Imports;

use App\Models\RevenuesData;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Carbon\Carbon;

class RevenuesDataImport implements ToCollection, WithHeadingRow, WithChunkReading
{
    protected int $companyId;
    protected int $uploadId;
    protected array $activeFields;
    protected array $fieldLabels;
    protected string $dateFormat;
    protected int $rowCount = 0;
    protected int $maxRows  = 50000;

    protected array $normalizedFieldMap = [];

    public function __construct(
        int    $companyId,
        int    $uploadId,
        array  $activeFields,
        array  $fieldLabels,
        string $dateFormat = 'DD/MM/YYYY'
    ) {
        $this->companyId    = $companyId;
        $this->uploadId     = $uploadId;
        $this->activeFields = $activeFields;
        $this->fieldLabels  = $fieldLabels;
        $this->dateFormat   = $dateFormat;

        // Build a normalized header → field_key map so column names in the
        // uploaded file are matched case/space-insensitively.
        foreach ($this->activeFields as $fieldKey) {
            $label = $this->fieldLabels[$fieldKey] ?? $fieldKey;
            $norm  = Str::lower(preg_replace('/\s+/', '_', trim($label)));
            $this->normalizedFieldMap[$norm] = $fieldKey;
        }
    }

    public function collection(Collection $rows): void
    {
        if ($this->rowCount >= $this->maxRows) return;

        $batch = [];

        foreach ($rows as $row) {
            if ($this->rowCount >= $this->maxRows) break;

            $rowArray = $row->toArray();
            if ($this->isEmptyRow($rowArray)) continue;

            // Normalize incoming column names
            $normalizedRow = [];
            foreach ($rowArray as $colName => $colValue) {
                $colNorm = Str::lower(preg_replace('/\s+/', '_', trim((string) $colName)));
                $normalizedRow[$colNorm] = $colValue;
            }

            $record = [
                'company_id' => $this->companyId,
                'upload_id'  => $this->uploadId,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            foreach ($this->normalizedFieldMap as $normHeader => $fieldKey) {
                $value            = $normalizedRow[$normHeader] ?? null;
                $record[$fieldKey] = $this->castValue($fieldKey, $value);
            }

            $batch[] = $record;
            $this->rowCount++;

            if (count($batch) >= $this->safeBatchSize()) {
                RevenuesData::insert($batch);
                $batch = [];
            }
        }

        if (!empty($batch)) {
            RevenuesData::insert($batch);
        }
    }

    /**
     * MySQL hard-limits prepared statement placeholders to 65,535.
     * Compute the max rows per INSERT dynamically so adding a column
     * never silently breaks uploads.
     *
     * Each record has 4 system fields (company_id, upload_id, created_at, updated_at)
     * + 1 date + 8 dimension fields + 4 metric fields = 17 active-field columns.
     * Maximum possible with all 13 user fields mapped = 17 total.
     */
    private function safeBatchSize(): int
    {
        // Use the worst-case column count (all 13 user fields + 4 system fields = 17),
        // or compute dynamically from activeFields for precision.
        $columns = count($this->activeFields) + 4; // +4 for company_id, upload_id, created_at, updated_at
        return (int) floor(65000 / $columns);       // 65,000 leaves a 535-placeholder safety margin
    }

    private function castValue(string $fieldKey, $value)
    {
        if ($value === null || $value === '') return null;

        $numericFields = [
            'interest_revenues_amount',
            'admin_fees_revenues_amount',
            'corridor_change_amount',
            'other_revenues_amount',
        ];

        $dateFields = ['date'];

        if (in_array($fieldKey, $numericFields)) {
            $clean = str_replace(',', '', (string) $value);
            return is_numeric($clean) ? (float) $clean : null;
        }

        if (in_array($fieldKey, $dateFields)) {
            return $this->parseDate($value);
        }

        return trim((string) $value);
    }

    private function parseDate($value): ?string
    {
        if ($value === null || $value === '') return null;

        try {
            // Excel serial date
            if (is_numeric($value) && $value > 1000) {
                return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($value)
                    ->format('Y-m-d');
            }

            $str = trim((string) $value);

            $carbonFormat = match ($this->dateFormat) {
                'DD/MM/YYYY' => 'd/m/Y',
                'MM/DD/YYYY' => 'm/d/Y',
                'YYYY/MM/DD' => 'Y/m/d',
                'DD-MM-YYYY' => 'd-m-Y',
                'MM-DD-YYYY' => 'm-d-Y',
                'YYYY-MM-DD' => 'Y-m-d',
                default      => 'd/m/Y',
            };

            return Carbon::createFromFormat($carbonFormat, $str)->format('Y-m-d');

        } catch (\Exception $e) {
            try {
                return Carbon::parse($value)->format('Y-m-d');
            } catch (\Exception $e2) {
                return null;
            }
        }
    }

    private function isEmptyRow(array $row): bool
    {
        return empty(array_filter($row, fn($v) => $v !== null && $v !== ''));
    }

    public function chunkSize(): int    { return $this->safeBatchSize(); }
    public function getRowCount(): int  { return $this->rowCount; }
    public function hitRowLimit(): bool { return $this->rowCount >= $this->maxRows; }
}