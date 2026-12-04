<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderStatusWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_manager_can_confirm_pending_order_and_cannot_skip_workflow_states(): void
    {
        $manager = $this->admin('order_manager', 'workflow-manager@example.test');
        $order = $this->order();

        $this->actingAs($manager)
            ->patchJson('/admin-api/orders/'.$order->id.'/status', [
                'status' => 'confirmed',
                'note' => 'تم تأكيد الطلب مع العميل',
            ])
            ->assertOk();

        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'from_status' => 'pending_confirmation',
            'to_status' => 'confirmed',
            'changed_by' => $manager->id,
            'note' => 'تم تأكيد الطلب مع العميل',
        ]);

        $this->patchJson('/admin-api/orders/'.$order->id.'/status', [
            'status' => 'delivered',
        ])->assertUnprocessable()->assertJsonValidationErrors(['status']);

        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertSame(1, OrderStatusHistory::query()->where('order_id', $order->id)->count());
    }

    public function test_product_manager_cannot_change_order_status(): void
    {
        $manager = $this->admin('product_manager', 'workflow-product@example.test');
        $order = $this->order();

        $this->actingAs($manager)
            ->patchJson('/admin-api/orders/'.$order->id.'/status', [
                'status' => 'confirmed',
            ])
            ->assertForbidden();

        $this->assertSame('pending_confirmation', $order->fresh()->status);
        $this->assertSame(0, OrderStatusHistory::query()->where('order_id', $order->id)->count());
    }

    public function test_delivered_order_is_terminal_and_cannot_be_cancelled(): void
    {
        $manager = $this->admin('order_manager', 'workflow-delivered@example.test');
        $order = $this->order('delivered');

        $this->actingAs($manager)
            ->patchJson('/admin-api/orders/'.$order->id.'/status', [
                'status' => 'cancelled',
            ])
            ->assertUnprocessable()->assertJsonValidationErrors(['status']);

        $this->assertSame('delivered', $order->fresh()->status);
    }

    private function admin(string $role, string $email): User
    {
        return User::query()->create([
            'name' => 'Workflow Staff',
            'email' => $email,
            'password' => 'a-strong-test-password',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function order(string $status = 'pending_confirmation'): Order
    {
        return Order::query()->create([
            'order_number' => 'MH-'.strtoupper(str_replace('.', '', uniqid('', true))),
            'customer_name' => 'Test Customer',
            'phone' => '01000000000',
            'city' => 'الغربية',
            'address' => 'Test street',
            'subtotal_piastres' => 10000,
            'shipping_piastres' => 2000,
            'total_piastres' => 12000,
            'status' => $status,
            'payment_method' => 'cash_on_delivery',
        ]);
    }
}
