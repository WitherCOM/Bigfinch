<?php

namespace Tests\Feature;

use App\Filament\Pages\MyDashboard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class DashboardQuickAddTest extends TestCase
{
    use RefreshDatabase;

    public function test_quick_add_button_links_to_the_quick_add_page(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('Create:Transaction', 'web'));
        $this->actingAs($user);

        Livewire::test(MyDashboard::class)
            ->assertActionVisible('quick_add')
            ->assertActionHasUrl('quick_add', route('quick-add'));
    }

    public function test_quick_add_button_is_hidden_without_permission(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(MyDashboard::class)->assertActionHidden('quick_add');
    }
}
