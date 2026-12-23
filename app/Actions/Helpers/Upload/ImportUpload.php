<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 07 Dec 2023 13:30:03 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Upload;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Lorisleiva\Actions\ActionManager;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Decorators\JobDecorator;
use Maatwebsite\Excel\Facades\Excel;

class ImportUpload
{
    use AsAction;

    public string $jobQueue = 'long-import';

    /**
     * The errors of the rows are written while the job runs, so it carries the language of whoever uploaded the file.
     */
    public static function makeJob(UploadedFile|string $file, object $import): JobDecorator
    {
        return new ActionManager::$jobDecorator(static::class, $file, $import, app()->getLocale());
    }

    public function handle(UploadedFile|string $file, $import, ?string $locale = null): void
    {
        $previousLocale = app()->getLocale();
        app()->setLocale($locale ?? $previousLocale);

        try {
            $this->import($file, $import);
        } finally {
            app()->setLocale($previousLocale);
        }
    }

    private function import(UploadedFile|string $file, $import): void
    {
        $realPath = storage_path('app/' . $file);

        $readerType = null;
        if ($file instanceof UploadedFile) {
            $extension = strtolower($file->getClientOriginalExtension());
            $readerType = match ($extension) {
                'xlsx' => \Maatwebsite\Excel\Excel::XLSX,
                'xls' => \Maatwebsite\Excel\Excel::XLS,
                'csv', 'txt' => \Maatwebsite\Excel\Excel::CSV,
                default => null,
            };
        }

        Excel::import(
            $import,
            is_string($file) ? $realPath : $file->path(),
            null,
            $readerType,
        );

        if (is_string($file)) {
            Storage::delete($file);
        }
    }

}
