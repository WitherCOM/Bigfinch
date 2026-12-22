<?php

namespace App\Filament\Actions\Transactions;

use App\Models\Transaction;
use App\Rules\TransactionDetailsWithinValueRule;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

class SplitAction extends Action
{
    /**
     * @param  array<int|string, mixed>  $selectedKeys
     */
    private static function selectedDetails(Transaction $record, array $selectedKeys): array
    {
        return collect($record->transaction_details)
            ->filter(fn ($detail, $key) => in_array((string) $key, array_map('strval', $selectedKeys), true))
            ->all();
    }

    public function setUp(): void
    {
        parent::setUp();
        $this->icon(Heroicon::ArrowsRightLeft);
        $this->schema([
            CheckboxList::make('detail_keys')
                ->label(__('Details to move to the new transaction'))
                ->visible(fn (Transaction $record) => filled($record->transaction_details))
                ->options(fn (Transaction $record) => collect($record->transaction_details)
                    ->mapWithKeys(fn ($detail, $key) => [$key => "{$detail['name']} ({$detail['value']})"])
                    ->all())
                ->live()
                ->afterStateUpdated(function (Transaction $record, Get $get, Set $set) {
                    $selected = self::selectedDetails($record, $get('detail_keys') ?? []);
                    $set('value', TransactionDetailsWithinValueRule::sum($selected) ?: null);
                }),
            TextInput::make('value')
                ->required()
                ->numeric()
                ->minValue(fn (Transaction $record, Get $get) => TransactionDetailsWithinValueRule::sum(
                    self::selectedDetails($record, $get('detail_keys') ?? [])
                ))
                ->maxValue(function (Transaction $record, Get $get) {
                    $remaining = collect($record->transaction_details)->except(
                        array_map('intval', $get('detail_keys') ?? [])
                    )->all();

                    return round($record->value - TransactionDetailsWithinValueRule::sum($remaining), 2);
                }),
            TextInput::make('description')
                ->afterStateHydrated(function (TextInput $component, Transaction $transaction) {
                    $component->state($transaction->description);
                })
                ->required(),
            Select::make('category_id')
                ->afterStateHydrated(function (Select $component, Transaction $transaction) {
                    $component->state($transaction->category_id);
                })
                ->preload()
                ->relationship('category', 'name')
                ->searchable(),
        ]);
        $this->action(function (Transaction $record, array $data) {
            $mergeId = $record->merge_id;
            if (is_null($mergeId)) {
                $mergeId = Str::uuid()->toString();
            }
            $movedKeys = array_map('intval', $data['detail_keys'] ?? []);
            $movedDetails = collect($record->transaction_details)->only($movedKeys)->values()->all();
            $remainingDetails = collect($record->transaction_details)->except($movedKeys)->values()->all();

            $transaction = $record->replicate(['id']);
            $transaction->value = $data['value'];
            $transaction->category_id = $data['category_id'];
            $transaction->description = $data['description'];
            $transaction->transaction_details = $movedDetails;
            $transaction->merge_id = $mergeId;
            $transaction->save();
            $record->refresh();
            $record->update([
                'value' => $record->value - $data['value'],
                'transaction_details' => $remainingDetails,
                'merge_id' => $mergeId,
            ]);
        });

    }
}
