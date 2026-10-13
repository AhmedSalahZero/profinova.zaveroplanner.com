<?php

namespace App\Jobs;

use App\Models\RevenuesUpload;
use App\Imports\RevenuesDataImport;
use App\Http\Controllers\RevenuesAnalysisController;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessRevenuesUpload implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;
    public int $tries   = 1;

    public function __construct(protected int $uploadId) {}

    public function handle(): void
    {
        $upload = RevenuesUpload::findOrFail($this->uploadId);

        try {
            // Resolve active fields and their labels from the controller constant
            $fields       = RevenuesAnalysisController::FIELDS;
            $activeFields = array_keys($fields); // all fields are always active for revenues

            $importer = new RevenuesDataImport(
                $upload->company_id,
                $upload->id,
                $activeFields,
                $fields,
                $upload->date_format
            );

            Excel::import($importer, Storage::path($upload->file_path));

            $upload->update([
                'status'    => 'done',
                'row_count' => $importer->getRowCount(),
            ]);

        } catch (\Throwable $e) {
            $upload->update(['status' => 'failed']);
            throw $e;
        }
    }
}