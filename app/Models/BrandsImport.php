<?php

namespace App\Models;

use App\Models\Brand;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Illuminate\Support\Str;
use App\Traits\PreventDemoModeChanges;

//class ProductsImport implements ToModel, WithHeadingRow, WithValidation
class BrandsImport implements ToCollection, WithHeadingRow, ToModel
{
    use PreventDemoModeChanges;

    private $rows = 0;

    public function collection(Collection $rows)
    {
        $added = 0;
        $skipped = [];
        $seen = [];
        foreach ($rows as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $key = mb_strtolower($name);
            // Blank, over-long (column is 50 chars) or already existing names
            // used to be saved anyway, cut short or as duplicates.
            if ($name === '' || mb_strlen($name) > 50 || isset($seen[$key])
                || Brand::whereRaw('LOWER(TRIM(name)) = ?', [$key])->exists()) {
                if ($name !== '') {
                    $skipped[] = $name;
                }
                continue;
            }
            $seen[$key] = true;

            Brand::create([
                'name' => $name,
                'logo' => $this->downloadLogo($row['logo'] ?? null),
                'slug' => \App\Support\MasterGuard::resolveSlug('brands', null, $name),
                'meta_title' => $row['meta_title'] ?? null,
                'meta_description' => $row['meta_description'] ?? null,
            ]);
            $added++;
        }

        if ($skipped === []) {
            flash(translate('Brands imported successfully') . ': ' . $added)->success();
        } else {
            flash(translate('Brands imported') . ': ' . $added . '. ' . translate('Skipped (blank, longer than 50 characters or already existing)') . ': ' . implode(', ', array_slice($skipped, 0, 20)) . (count($skipped) > 20 ? ' ...' : ''))->warning();
        }
        
    }

    public function model(array $row)
    {
        ++$this->rows;
    }

    public function downloadLogo($url)
    {
        try {
            $upload = new Upload;
            $upload->external_link = $url;
            $upload->type = 'image';
            $upload->save();

            return $upload->id;
        } catch (\Exception $e) {
        }
        return null;
    }
}
