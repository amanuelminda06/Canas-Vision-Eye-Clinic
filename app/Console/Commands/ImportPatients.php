<?php

namespace App\Console\Commands;

use App\Imports\PatientsImport;
use Illuminate\Console\Command;

class ImportPatients extends Command
{
    protected $signature = 'patients:import {path : Path to the .xlsx file} {--user= : ID of the user to record as author}';
    protected $description = 'Import old patients and clinical visits from the clinic Excel workbook';

    public function handle(): int
    {
        $path = $this->argument('path');
        if (! is_file($path)) {
            $this->error("File not found: $path");
            return self::FAILURE;
        }

        $result = (new PatientsImport($this->option('user')))->run($path);

        foreach ($result as $sheet => $count) {
            $this->line("$sheet: $count patients");
        }
        $this->info('Done. Total: ' . array_sum($result));

        return self::SUCCESS;
    }
}
