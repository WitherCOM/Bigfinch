<?php

namespace App\Filament\Pages;

use App\Filament\Infolists\Components\PrettyJsonEntry;
use App\Models\Transaction;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;

class ComparePage extends Page
{
    use InteractsWithSchemas;

    protected string $view = 'filament.pages.compare-page';

    protected static bool $shouldRegisterNavigation = false;

    public Collection $transactions;

    public function mount(): void
    {
        $ids = request()->query('ids');
        if (! is_array($ids)) {
            abort(400);
        }
        $this->transactions = Transaction::query()->whereIn('id', $ids)->with([
            'category',
            'currency',
            'integration',
        ])->get();
        if ($this->transactions->count() != count($ids)) {
            abort(404);
        }
    }

    protected function compareSchema(Schema $schema, Transaction $transaction): Schema
    {
        return $schema
            ->record($transaction)
            ->components([
                TextEntry::make('description'),
                TextEntry::make('integration.institution_name')->label('Bank'),
                TextEntry::make('direction'),
                TextEntry::make('formatted_value'),
                TextEntry::make('date')->date(),
                TextEntry::make('merchant'),
                TextEntry::make('currency.iso_code'),
                TextEntry::make('category.name')->label('Category'),
                TextEntry::make('tags')->badge(),
                PrettyJsonEntry::make('open_banking_transaction'),
            ]);

    }
}
