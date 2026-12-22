<?php

namespace App\Http\Controllers;

use App\Enums\Direction;
use App\Http\Requests\StoreQuickTransactionRequest;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class QuickTransactionController extends Controller
{
    /**
     * Language codes of the OCR training data found on disk. Dropping another
     * `<code>.traineddata.gz` file into the folder makes it selectable.
     *
     * @return array<int, array{code: string, label: string}>
     */
    private function ocrLanguages(): array
    {
        $labels = ['eng' => 'English', 'hun' => 'Magyar', 'deu' => 'Deutsch', 'fra' => 'Français', 'spa' => 'Español', 'ita' => 'Italiano'];

        return collect(glob(public_path('js/vendor/tesseract/lang/*.traineddata.gz')) ?: [])
            ->map(fn (string $path) => basename($path, '.traineddata.gz'))
            ->sort()
            ->map(fn (string $code) => ['code' => $code, 'label' => $labels[$code] ?? $code])
            ->values()
            ->all();
    }

    public function show(): View
    {
        Gate::authorize('create', Transaction::class);

        $user = auth()->user();

        return view('pwa.quick-add', [
            'currencies' => Currency::query()->orderBy('iso_code')->get(['id', 'iso_code']),
            'categories' => Category::query()
                ->where(fn ($query) => $query->where('user_id', $user->id)->orWhereNull('user_id'))
                ->orderBy('name')
                ->get(['id', 'name']),
            'directions' => collect(Direction::cases())->map(fn (Direction $direction) => [
                'value' => $direction->value,
                'label' => __($direction->getLabel()),
            ]),
            'defaultCurrencyId' => $user->default_currency_id,
            'ocrLanguages' => $this->ocrLanguages(),
        ]);
    }

    public function token(): JsonResponse
    {
        Gate::authorize('create', Transaction::class);

        return response()->json(['token' => csrf_token()]);
    }

    /**
     * Idempotent on the client generated common_id so a queued transaction
     * that is retried after a lost response is never created twice.
     */
    public function store(StoreQuickTransactionRequest $request): JsonResponse
    {
        $data = $request->validated();

        $existing = Transaction::withTrashed()
            ->where('user_id', $request->user()->id)
            ->where('common_id', $data['common_id'])
            ->first();

        if ($existing) {
            return response()->json(['id' => $existing->id]);
        }

        $transaction = new Transaction(collect($data)->except('common_id')->all());
        $transaction->user_id = $request->user()->id;
        $transaction->common_id = $data['common_id'];
        $transaction->save();

        return response()->json(['id' => $transaction->id], 201);
    }
}
