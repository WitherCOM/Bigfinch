<?php

namespace App\Filament\Forms\Components;

use App\Rules\TransactionDetailsWithinValueRule;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;

/**
 * Optional structured breakdown of a transaction: a list of name/value pairs
 * in the currency of the parent transaction.
 */
class TransactionDetailsRepeater extends Repeater
{
    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(__('Transaction details'))
            ->schema([
                TextInput::make('name')
                    ->label(__('Name'))
                    ->required()
                    ->maxLength(255),
                TextInput::make('value')
                    ->label(__('Value'))
                    ->required()
                    ->minValue(0)
                    ->numeric(),
            ])
            ->rules([
                fn (Get $get, ?Model $record): TransactionDetailsWithinValueRule => new TransactionDetailsWithinValueRule(
                    $get('value') ?? $record?->value
                ),
            ])
            ->columns(2)
            ->defaultItems(0)
            ->addActionLabel(__('Add detail'))
            ->columnSpanFull();
    }
}
