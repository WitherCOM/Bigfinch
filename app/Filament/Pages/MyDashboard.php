<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\CompleteTransactions;
use App\Models\Transaction;
use Filament\Actions\Action;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;

class MyDashboard extends Dashboard
{
    public function getWidgets(): array
    {
        return [
            CompleteTransactions::class,
        ];
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('quick_add')
                ->label(__('Quick add'))
                ->icon(Heroicon::Bolt)
                ->url(route('quick-add'))
                ->visible(fn (): bool => auth()->user()?->can('create', Transaction::class) ?? false),
        ];
    }
}
