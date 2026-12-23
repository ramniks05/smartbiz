<?php

namespace App\Console\Commands;

use App\Modules\BusinessTemplate\Actions\SyncBusinessTemplates;
use App\Modules\BusinessTemplate\Models\BusinessType;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('business-templates:sync')]
#[Description('Register all code-defined business templates and their versions in the database')]
class SyncBusinessTemplatesCommand extends Command
{
    public function handle(SyncBusinessTemplates $syncBusinessTemplates): int
    {
        $businessTypes = $syncBusinessTemplates->handle();

        $this->table(
            ['Code', 'Name', 'Current Version'],
            array_map(fn (BusinessType $type): array => [$type->code, $type->name, $type->current_version], $businessTypes),
        );

        return self::SUCCESS;
    }
}
