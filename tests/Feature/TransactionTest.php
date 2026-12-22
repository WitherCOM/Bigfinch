<?php

namespace Tests\Feature;

use App\Enums\Direction;
use App\Filament\Resources\Transactions\Pages\CreateTransaction;
use App\Filament\Resources\Transactions\Pages\EditTransaction;
use App\Filament\Resources\Transactions\Pages\ListTransactions;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class TransactionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        foreach (['Transaction', 'Category'] as $model) {
            foreach (['ViewAny', 'View', 'Create', 'Update', 'Delete', 'ForceDelete'] as $ability) {
                $user->givePermissionTo(Permission::findOrCreate($ability.':'.$model, 'web'));
            }
        }
        $user->user_timezone = 'Europe/Budapest';
        $user->save();
        $this->actingAs($user);
        Livewire::actingAs($user);
        (new CurrencySeeder)->run();
    }

    public function test_create_transaction_manually(): void
    {
        Livewire::test(CreateTransaction::class)
            ->assertSuccessful();
        Livewire::test(CreateTransaction::class)
            ->fillForm([
                'description' => 'Test Transaction',
                'value' => 300,
                'currency_id' => Currency::all()->random()->id,
                'direction' => Direction::EXPENSE->value,
                'date' => '2019-01-01 10:00:00',
                'category_id' => Category::factory()->create()->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertDatabaseHas('transactions', [
            'description' => 'Test Transaction',
            'date' => '2019-01-01 09:00:00',
        ]);
        $this->assertEquals('2019-01-01 09:00:00', Transaction::first()->date->format('Y-m-d H:i:s'));
    }

    public function test_update_transaction_without_date_modify(): void
    {
        Category::factory()->create();
        $originalDate = '2019-01-01 09:00:00';
        $transaction = Transaction::factory()->create();
        $transaction->date = $originalDate;
        $transaction->save();
        Livewire::test(EditTransaction::class, [
            'record' => $transaction->id,
        ])
            ->assertOk()
            ->assertSchemaStateSet(['date' => $originalDate])
            ->fillForm([
                'description' => 'EditTransaction',
            ])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertDatabaseHas('transactions', [
            'description' => 'EditTransaction',
            'date' => $originalDate,
        ]);
    }

    public function test_transaction_details_are_optional_on_create(): void
    {
        Livewire::test(CreateTransaction::class)
            ->fillForm([
                'description' => 'No details',
                'value' => 300,
                'currency_id' => Currency::all()->random()->id,
                'direction' => Direction::EXPENSE->value,
                'date' => '2019-01-01 10:00:00',
                'category_id' => Category::factory()->create()->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertNull(Transaction::first()->transaction_details);
    }

    public function test_transaction_details_can_be_stored_on_create(): void
    {
        Livewire::test(CreateTransaction::class)
            ->fillForm([
                'description' => 'With details',
                'value' => 300,
                'currency_id' => Currency::all()->random()->id,
                'direction' => Direction::EXPENSE->value,
                'date' => '2019-01-01 10:00:00',
                'category_id' => Category::factory()->create()->id,
                'transaction_details' => [
                    ['name' => 'Milk', 'value' => 120],
                    ['name' => 'Bread', 'value' => 180],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $details = Transaction::first()->transaction_details;
        $this->assertCount(2, $details);
        $this->assertSame('Milk', $details[0]['name']);
        $this->assertEquals(180, $details[1]['value']);
    }

    public function test_transaction_detail_requires_name_and_numeric_value(): void
    {
        Livewire::test(CreateTransaction::class)
            ->fillForm([
                'description' => 'Invalid details',
                'value' => 300,
                'currency_id' => Currency::all()->random()->id,
                'direction' => Direction::EXPENSE->value,
                'date' => '2019-01-01 10:00:00',
                'transaction_details' => [
                    ['name' => '', 'value' => 'abc'],
                ],
            ])
            ->call('create')
            ->assertHasFormErrors([
                'transaction_details.0.name' => 'required',
                'transaction_details.0.value' => 'numeric',
            ]);

        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_transaction_details_can_be_edited_and_cleared(): void
    {
        Category::factory()->create();
        $transaction = Transaction::factory()->create([
            'transaction_details' => [['name' => 'Milk', 'value' => 120]],
        ]);

        $component = Livewire::test(EditTransaction::class, ['record' => $transaction->id])
            ->assertOk()
            ->assertSchemaStateSet(fn (array $state) => $state['transaction_details'][array_key_first($state['transaction_details'])]['name'] === 'Milk')
            ->fillForm(['transaction_details' => [['name' => 'Eggs', 'value' => 50]]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Eggs', $transaction->refresh()->transaction_details[0]['name']);

        $component->fillForm(['transaction_details' => []])->call('save')->assertHasNoFormErrors();

        $this->assertNull($transaction->refresh()->transaction_details);
    }

    public function test_transaction_details_cannot_exceed_the_transaction_value(): void
    {
        Livewire::test(CreateTransaction::class)
            ->fillForm([
                'description' => 'Too much',
                'value' => 100,
                'currency_id' => Currency::all()->random()->id,
                'direction' => Direction::EXPENSE->value,
                'date' => '2019-01-01 10:00:00',
                'transaction_details' => [
                    ['name' => 'Milk', 'value' => 60],
                    ['name' => 'Bread', 'value' => 60],
                ],
            ])
            ->call('create')
            ->assertHasFormErrors(['transaction_details']);

        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_transaction_details_equal_to_the_value_are_accepted(): void
    {
        Livewire::test(CreateTransaction::class)
            ->fillForm([
                'description' => 'Exact',
                'value' => 100,
                'currency_id' => Currency::all()->random()->id,
                'direction' => Direction::EXPENSE->value,
                'date' => '2019-01-01 10:00:00',
                'transaction_details' => [
                    ['name' => 'Milk', 'value' => 40.1],
                    ['name' => 'Bread', 'value' => 59.9],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();
    }

    private function splitTransactionWithDetails(): Transaction
    {
        Category::factory()->create();

        return Transaction::factory()->create([
            'direction' => Direction::EXPENSE->value,
            'value' => 1000,
            'transaction_details' => [
                ['name' => 'Milk', 'value' => 120],
                ['name' => 'Bread', 'value' => 80],
                ['name' => 'Eggs', 'value' => 50],
            ],
        ]);
    }

    public function test_split_moves_the_selected_details_and_calculates_the_values(): void
    {
        $transaction = $this->splitTransactionWithDetails();

        Livewire::test(ListTransactions::class)
            ->set('activeTab', 'all')
            ->mountTableAction('split', $transaction)
            ->setTableActionData(['detail_keys' => [0, 2], 'description' => 'Part'])
            ->assertTableActionDataSet(['value' => 170])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $split = Transaction::where('description', 'Part')->first();
        $this->assertEquals(170, $split->value);
        $this->assertSame(['Milk', 'Eggs'], array_column($split->transaction_details, 'name'));

        $transaction->refresh();
        $this->assertEquals(830, $transaction->value);
        $this->assertSame(['Bread'], array_column($transaction->transaction_details, 'name'));
    }

    public function test_split_value_cannot_be_lower_than_the_selected_details(): void
    {
        $transaction = $this->splitTransactionWithDetails();

        Livewire::test(ListTransactions::class)
            ->set('activeTab', 'all')
            ->callTableAction('split', $transaction, ['detail_keys' => [0], 'value' => 100, 'description' => 'Part'])
            ->assertHasTableActionErrors(['value']);

        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_split_value_cannot_leave_less_than_the_remaining_details(): void
    {
        $transaction = $this->splitTransactionWithDetails();

        Livewire::test(ListTransactions::class)
            ->set('activeTab', 'all')
            ->callTableAction('split', $transaction, ['detail_keys' => [0], 'value' => 900, 'description' => 'Part'])
            ->assertHasTableActionErrors(['value']);

        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_split_without_details_still_works(): void
    {
        Category::factory()->create();
        $transaction = Transaction::factory()->create(['direction' => Direction::EXPENSE->value, 'value' => 1000]);

        Livewire::test(ListTransactions::class)
            ->set('activeTab', 'all')
            ->callTableAction('split', $transaction, ['value' => 400, 'description' => 'Part'])
            ->assertHasNoTableActionErrors();

        $this->assertEquals(600, $transaction->refresh()->value);
        $this->assertNull($transaction->transaction_details);
        $this->assertNull(Transaction::where('description', 'Part')->first()->transaction_details);
    }
}
