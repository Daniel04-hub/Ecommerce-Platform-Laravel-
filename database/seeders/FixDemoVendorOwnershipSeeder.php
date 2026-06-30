<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Seeder;

class FixDemoVendorOwnershipSeeder extends Seeder
{
    public function run(): void
    {
        // Goal: Ensure demo vendor account owns the demo catalog and sees the demo orders.
        // This is a one-time local repair for inconsistent dev/demo data.

        $targetUser = User::where('email', 'vendor@gmail.com')->first();
        if (! $targetUser) {
            $this->command?->warn('FixDemoVendorOwnershipSeeder: vendor@gmail.com not found; nothing to fix.');
            return;
        }

        $targetVendor = Vendor::firstOrCreate(
            ['user_id' => $targetUser->id],
            [
                'company_name' => 'Demo Vendor',
                'gst_number' => null,
                'address' => 'Demo Address',
                'status' => 'approved',
            ]
        );

        // In the current broken demo data, Acme Supplies is owned by customer@example.com.
        $sourceVendor = Vendor::where('company_name', 'Acme Supplies')->first();
        if (! $sourceVendor || $sourceVendor->id === $targetVendor->id) {
            $this->command?->info('FixDemoVendorOwnershipSeeder: No source vendor to merge.');
            return;
        }

        // Move products (and their orders) from source vendor -> target vendor.
        $productIds = Product::where('vendor_id', $sourceVendor->id)->pluck('id');

        if ($productIds->isNotEmpty()) {
            Product::whereIn('id', $productIds)->update(['vendor_id' => $targetVendor->id]);

            // Orders should follow the product vendor.
            Order::whereIn('product_id', $productIds)->update(['vendor_id' => $targetVendor->id]);
        }

        // Final consistency pass: if any orders vendor_id doesn't match product.vendor_id, fix it.
        $mismatchedOrders = Order::query()
            ->whereHas('product')
            ->with('product:id,vendor_id')
            ->get()
            ->filter(fn (Order $o) => (int) $o->vendor_id !== (int) $o->product->vendor_id);

        foreach ($mismatchedOrders as $order) {
            $order->vendor_id = $order->product->vendor_id;
            $order->save();
        }

        // If the source vendor has no remaining products/orders, remove it so customers don't look like vendors.
        $hasProducts = Product::where('vendor_id', $sourceVendor->id)->exists();
        $hasOrders = Order::where('vendor_id', $sourceVendor->id)->exists();

        if (! $hasProducts && ! $hasOrders) {
            $sourceVendor->delete();
        }

        $this->command?->info('FixDemoVendorOwnershipSeeder: Completed.');
    }
}
