<?php

namespace App\Http\Requests;

use App\Enums\Direction;
use App\Models\Transaction;
use App\Rules\TransactionDetailsWithinValueRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreQuickTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Transaction::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $userId = $this->user()->id;

        return [
            'common_id' => ['required', 'uuid'],
            'description' => ['required', 'string', 'max:255'],
            'value' => ['required', 'numeric', 'min:0'],
            'currency_id' => ['required', 'uuid', Rule::exists('currencies', 'id')],
            'direction' => ['required', Rule::enum(Direction::class)],
            'date' => ['required', 'date'],
            'category_id' => ['nullable', 'uuid', Rule::exists('categories', 'id')->where(
                fn ($query) => $query->where('user_id', $userId)->orWhereNull('user_id')
            )],
            'merchant' => ['nullable', 'string', 'max:255'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:50'],
            'transaction_details' => ['nullable', 'array', new TransactionDetailsWithinValueRule($this->input('value'))],
            'transaction_details.*.name' => ['required', 'string', 'max:255'],
            'transaction_details.*.value' => ['required', 'numeric', 'min:0'],
        ];
    }
}
