<?php

namespace App\Filament\Actions\Transactions;

use Filament\Actions\BulkAction;
use Illuminate\Support\Collection;

class CompareBulkAction extends BulkAction
{
    public function setUp(): void
    {
        parent::setUp();
        $this->action(function (Collection $records, array $data) {
            $this->redirect(
                route('filament.admin.pages.compare-page', ['ids' => $records->pluck('id')->toArray()])
            );
        });

    }
}
