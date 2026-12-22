<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Currency;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PwaTest extends TestCase
{
    use RefreshDatabase;

    private function userWithCreatePermission(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('Create:Transaction', 'web'));

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'common_id' => (string) Str::uuid(),
            'description' => 'Coffee',
            'value' => '3.50',
            'currency_id' => Currency::first()->id,
            'direction' => 'expense',
            'date' => '2026-11-13T08:30:00.000Z',
            'category_id' => null,
            'merchant' => 'Cafe',
            'tags' => ['food', 'morning'],
        ], $overrides);
    }

    protected function setUp(): void
    {
        parent::setUp();
        (new CurrencySeeder)->run();
    }

    public function test_manifest_is_public_and_starts_at_the_standalone_page(): void
    {
        $response = $this->get(route('pwa.manifest'))
            ->assertSuccessful()
            ->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJsonPath('display', 'standalone')
            ->assertJsonPath('start_url', '/quick-add')
            ->assertJsonCount(2, 'icons');

        foreach ($response->json('icons') as $icon) {
            $this->assertFileExists(public_path(ltrim(parse_url($icon['src'], PHP_URL_PATH), '/')));
        }
    }

    public function test_service_worker_and_assets_exist_and_cache_the_page(): void
    {
        $this->assertFileExists(public_path('offline.html'));
        $this->assertFileExists(public_path('js/quick-add.js'));
        $this->assertStringContainsString("'/quick-add'", file_get_contents(public_path('sw.js')));
    }

    public function test_service_worker_syncs_the_offline_queue_in_the_background(): void
    {
        $this->assertFileExists(public_path('js/quick-add-queue.js'));

        $worker = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString("importScripts('/js/quick-add-queue.js')", $worker);
        $this->assertStringContainsString("addEventListener('sync'", $worker);
        $this->assertStringContainsString("'/js/quick-add-queue.js'", explode('importScripts', $worker)[0]);
    }

    public function test_ocr_engine_is_installed_by_npm_and_not_committed(): void
    {
        $package = json_decode(file_get_contents(base_path('package.json')), true);

        $this->assertStringContainsString('copy-ocr-assets.mjs', $package['scripts']['postinstall']);
        foreach (['tesseract.js', '@tesseract.js-data/hun', '@tesseract.js-data/eng'] as $dependency) {
            $this->assertArrayHasKey($dependency, $package['devDependencies']);
        }
        $this->assertFileExists(resource_path('js/copy-ocr-assets.mjs'));
        $this->assertStringContainsString('/public/js/vendor/tesseract', file_get_contents(base_path('.gitignore')));

        $this->assertFileExists(public_path('js/quick-add-ocr.js'));
        $this->assertFileExists(public_path('js/quick-add-receipt-parser.js'));

        $worker = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString('/js/quick-add-ocr.js', $worker);
        $this->assertStringContainsString('/js/vendor/', $worker);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('quick-add'))->assertRedirect(route('filament.app.auth.login'));
    }

    public function test_user_without_permission_cannot_open_the_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('quick-add'))
            ->assertForbidden();
    }

    public function test_page_is_standalone_and_lists_currencies_and_own_categories(): void
    {
        $user = $this->userWithCreatePermission();
        $own = Category::factory()->create(['user_id' => $user->id, 'name' => 'Own category']);
        $foreign = Category::factory()->create(['user_id' => User::factory()->create()->id, 'name' => 'Foreign category']);

        $this->actingAs($user)
            ->get(route('quick-add'))
            ->assertSuccessful()
            ->assertSee(route('pwa.manifest'), false)
            ->assertSee('js/quick-add-queue.js', false)
            ->assertSee('js/quick-add.js', false)
            ->assertSee(Currency::first()->iso_code)
            ->assertSee($own->name)
            ->assertDontSee($foreign->name)
            ->assertDontSee('fi-sidebar', false)
            ->assertDontSee('livewire', false);
    }

    public function test_page_offers_receipt_scanning_with_the_available_languages(): void
    {
        $created = [];
        foreach (['eng', 'hun'] as $code) {
            $path = public_path("js/vendor/tesseract/lang/{$code}.traineddata.gz");
            if (! file_exists($path)) {
                File::ensureDirectoryExists(dirname($path));
                File::put($path, '');
                $created[] = $path;
            }
        }
        $this->beforeApplicationDestroyed(fn () => File::delete($created));

        $this->actingAs($this->userWithCreatePermission())
            ->get(route('quick-add'))
            ->assertSuccessful()
            ->assertSee('id="scan-camera"', false)
            ->assertSee('capture="environment"', false)
            ->assertSee('id="scan-file"', false)
            ->assertSee('value="hun"', false)
            ->assertSee('value="eng"', false)
            ->assertSee('js/quick-add-ocr.js', false)
            ->assertSee('js/vendor/tesseract/tesseract.min.js', false)
            ->assertSee("defaultLanguages: ['hun', 'eng']", false);
    }

    public function test_transaction_can_be_stored(): void
    {
        $user = $this->userWithCreatePermission();
        $payload = $this->payload();

        $this->actingAs($user)
            ->postJson(route('quick-add.store'), $payload)
            ->assertCreated();

        $transaction = Transaction::where('common_id', $payload['common_id'])->first();
        $this->assertNotNull($transaction);
        $this->assertSame($user->id, $transaction->user_id);
        $this->assertSame('Coffee', $transaction->description);
        $this->assertSame(['food', 'morning'], $transaction->tags);
    }

    public function test_transaction_with_details_can_be_stored(): void
    {
        $user = $this->userWithCreatePermission();
        $payload = $this->payload(['value' => '10', 'transaction_details' => [
            ['name' => 'Coffee', 'value' => '3.5'],
            ['name' => 'Cake', 'value' => '6.5'],
        ]]);

        $this->actingAs($user)->postJson(route('quick-add.store'), $payload)->assertCreated();

        $details = Transaction::where('common_id', $payload['common_id'])->first()->transaction_details;
        $this->assertSame(['Coffee', 'Cake'], array_column($details, 'name'));
    }

    public function test_details_exceeding_the_value_or_incomplete_are_rejected(): void
    {
        $user = $this->userWithCreatePermission();

        $this->actingAs($user)
            ->postJson(route('quick-add.store'), $this->payload(['value' => '10', 'transaction_details' => [
                ['name' => 'A', 'value' => '6'],
                ['name' => 'B', 'value' => '5'],
            ]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['transaction_details']);

        $this->actingAs($user)
            ->postJson(route('quick-add.store'), $this->payload(['transaction_details' => [['name' => '', 'value' => '-1']]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['transaction_details.0.name', 'transaction_details.0.value']);

        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_retrying_the_same_queued_transaction_does_not_duplicate_it(): void
    {
        $user = $this->userWithCreatePermission();
        $payload = $this->payload();

        $this->actingAs($user)->postJson(route('quick-add.store'), $payload)->assertCreated();
        $this->actingAs($user)->postJson(route('quick-add.store'), $payload)->assertOk();

        $this->assertSame(1, Transaction::where('common_id', $payload['common_id'])->count());
    }

    public function test_invalid_data_is_rejected(): void
    {
        $user = $this->userWithCreatePermission();
        $foreignCategory = Category::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->actingAs($user)
            ->postJson(route('quick-add.store'), $this->payload([
                'description' => '',
                'value' => -5,
                'direction' => 'nonsense',
                'currency_id' => (string) Str::uuid(),
                'category_id' => $foreignCategory->id,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['description', 'value', 'direction', 'currency_id', 'category_id']);

        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_store_requires_authentication_and_permission(): void
    {
        $this->postJson(route('quick-add.store'), $this->payload())->assertUnauthorized();

        $this->actingAs(User::factory()->create())
            ->postJson(route('quick-add.store'), $this->payload())
            ->assertForbidden();

        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_token_endpoint_returns_a_csrf_token_for_authorised_users_only(): void
    {
        $this->getJson(route('quick-add.token'))->assertUnauthorized();

        $this->actingAs($this->userWithCreatePermission())
            ->getJson(route('quick-add.token'))
            ->assertSuccessful()
            ->assertJsonStructure(['token']);
    }
}
