<?php

namespace App\Filament\Actions\Transactions;

use App\Engine\OpenBankingEngine;
use App\Models\Transaction;
use Filament\Actions\Action;
use Illuminate\Support\Facades\Auth;

class SetOriginalAction extends Action
{
    public function setUp(): void
    {
        parent::setUp();
        $this->action(function (Transaction $record) {
            if (! is_null($record->open_banking_transaction)) {
                $record->setRawAttributes(OpenBankingEngine::parse($record->open_banking_transaction, Auth::user()));
                $record->save();
            }
        });
    }
}
