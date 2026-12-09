<?php

namespace Tests\Feature\Admin;

use App\Models\PhotoSlotPurchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPhotoSlotPurchasesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_listing_includes_why_a_purchase_failed(): void
    {
        $failed = PhotoSlotPurchase::factory()
            ->create([
                'status' => PhotoSlotPurchase::STATUS_FAILED,
                'failure_reason' => 'Request Cancelled by user.',
            ]);
        $paid = PhotoSlotPurchase::factory()
            ->paid()
            ->create();

        $admin = User::factory()
            ->create(['email' => config('admin.email')]);

        $rows = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/photo-slot-purchases')
            ->assertOk()
            ->collect('data')
            ->keyBy('id');

        $this->assertSame('Request Cancelled by user.', $rows[$failed->id]['failureReason']);
        $this->assertNull($rows[$paid->id]['failureReason']);
    }
}
