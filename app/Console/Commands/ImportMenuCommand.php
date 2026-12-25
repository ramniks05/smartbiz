<?php

namespace App\Console\Commands;

use App\Modules\Catalog\Actions\ImportMenu;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;
use Throwable;

#[Signature('menu:import {shop_code : Shop code, e.g. DC1002} {file : JSON file of sections and items} {--dry-run : Show what would change without saving}')]
#[Description('Import a menu (sections and dishes) into a shop from a JSON file')]
class ImportMenuCommand extends Command
{
    public function handle(ImportMenu $importMenu): int
    {
        $vendor = Vendor::query()->where('shop_code', mb_strtoupper((string) $this->argument('shop_code')))->first();

        if ($vendor === null) {
            $this->error("No shop with code {$this->argument('shop_code')}.");

            return self::FAILURE;
        }

        try {
            $sections = $this->sections((string) $this->argument('file'));
        } catch (JsonException|ValidationException $exception) {
            $this->error('The menu file is not valid: '.$exception->getMessage());

            return self::FAILURE;
        }

        DB::beginTransaction();

        try {
            $result = $importMenu->handle($vendor, $sections);
        } catch (Throwable $exception) {
            DB::rollBack();
            $this->error('Nothing was imported: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->option('dry-run') ? DB::rollBack() : DB::commit();

        $this->info(($this->option('dry-run') ? '[dry run] ' : '')."{$vendor->business_name} ({$vendor->shop_code})");
        $this->table(['Result', 'Dishes'], [
            ['Added', count($result['created'])],
            ['Put into a section', count($result['sectioned'])],
            ['Already on the menu', count($result['unchanged'])],
        ]);

        return self::SUCCESS;
    }

    /**
     * @return list<array{section: string, items: list<array{name: string, price_rupees: int|float, description?: ?string, properties?: array<string, mixed>}>}>
     *
     * @throws JsonException
     * @throws ValidationException
     */
    private function sections(string $file): array
    {
        $path = is_file($file) ? $file : base_path($file);

        if (! is_file($path)) {
            throw ValidationException::withMessages(['file' => "File {$file} not found."]);
        }

        $sections = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        Validator::make(['sections' => $sections], [
            'sections' => ['required', 'array', 'list'],
            'sections.*.section' => ['required', 'string', 'max:255'],
            'sections.*.items' => ['required', 'array', 'list'],
            'sections.*.items.*.name' => ['required', 'string', 'max:255'],
            'sections.*.items.*.price_rupees' => ['required', 'numeric', 'min:1', 'max:100000'],
            'sections.*.items.*.description' => ['nullable', 'string', 'max:1000'],
            'sections.*.items.*.properties' => ['nullable', 'array'],
        ])->validate();

        return $sections;
    }
}
