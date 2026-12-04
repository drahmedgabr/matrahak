<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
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

    public function test_admin_can_cancel_dispatched_or_delivered_orders_with_a_note_without_automatically_restocking(): void
    {
        $manager = $this->admin('order_manager', 'workflow-late-cancel@example.test');

        foreach (['out_for_delivery', 'delivered'] as $status) {
            $category = Category::query()->create([
                'name' => 'Kids', 'slug' => 'late-cancel-'.uniqid(), 'is_active' => true,
            ]);
            $product = Product::query()->create([
                'category_id' => $category->id, 'name' => 'Returned Set',
                'slug' => 'late-cancel-'.uniqid(), 'status' => 'published', 'is_demo' => false,
            ]);
            $variant = ProductVariant::query()->create([
                'product_id' => $product->id, 'sku' => 'LATE-'.uniqid(),
                'price_piastres' => 10000, 'stock_quantity' => 0, 'is_active' => true,
            ]);
            $order = $this->order($status);
            $order->items()->create([
                'product_variant_id' => $variant->id,
                'product_name' => 'Returned Set',
                'variant_sku' => $variant->sku,
                'quantity' => 1,
                'unit_price_piastres' => 10000,
                'line_total_piastres' => 10000,
            ]);

            $this->actingAs($manager)
                ->patchJson('/admin-api/orders/'.$order->id.'/status', ['status' => 'cancelled'])
                ->assertUnprocessable()->assertJsonValidationErrors(['note']);

            $this->patchJson('/admin-api/orders/'.$order->id.'/status', [
                'status' => 'cancelled',
                'note' => 'تم الإلغاء بقرار الإدارة بعد مراجعة حالة الشحنة',
            ])->assertOk();

            $this->assertSame('cancelled', $order->fresh()->status);
            $this->assertSame(0, $variant->fresh()->stock_quantity);
            $this->assertDatabaseHas('order_status_histories', [
                'order_id' => $order->id,
                'from_status' => $status,
                'to_status' => 'cancelled',
                'note' => 'تم الإلغاء بقرار الإدارة بعد مراجعة حالة الشحنة',
            ]);
        }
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
