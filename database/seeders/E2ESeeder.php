<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\FileType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\DownloadToken;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class E2ESeeder extends Seeder
{
    public const ADMIN_EMAIL = 'e2e-admin@bookil.test';

    public const CUSTOMER_EMAIL = 'e2e-customer@bookil.test';

    public const ORDER_NUMBER = 'BK-E2E-PAID-0001';

    public const PRODUCT_SLUG = 'e2e-systems-guide';

    /**
     * Seed deterministic E2E fixtures for Playwright verification outside production.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('E2ESeeder cannot execute in the production environment.');
        }

        $adminPassword = $this->requireEnvPassword('E2E_ADMIN_PASSWORD');
        $customerPassword = $this->requireEnvPassword('E2E_CUSTOMER_PASSWORD');

        $admin = User::query()->updateOrCreate(
            ['email' => self::ADMIN_EMAIL],
            [
                'name' => 'E2E Admin',
                'password' => Hash::make($adminPassword),
            ],
        );
        $admin->forceFill([
            'role' => UserRole::ADMIN,
            'email_verified_at' => now(),
        ])->save();

        $customer = User::query()->updateOrCreate(
            ['email' => self::CUSTOMER_EMAIL],
            [
                'name' => 'E2E Customer',
                'password' => Hash::make($customerPassword),
            ],
        );
        $customer->forceFill([
            'role' => UserRole::CUSTOMER,
            'email_verified_at' => now(),
        ])->save();

        $category = Category::query()->updateOrCreate(
            ['slug' => 'e2e-technology'],
            [
                'name' => 'Technology',
                'description' => 'Playwright E2E technology books.',
                'is_active' => true,
            ],
        );

        $pdfBytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
        $filePath = 'ebooks/e2e-systems-guide.pdf';
        $privateDisk = (string) config('filesystems.private_disk', 'local');
        Storage::disk($privateDisk)->put($filePath, $pdfBytes);

        $product = Product::query()->updateOrCreate(
            ['slug' => self::PRODUCT_SLUG],
            [
                'category_id' => $category->id,
                'title' => 'E2E Systems Guide',
                'author' => 'Bookil QA',
                'description' => 'Sample digital publication used to verify Playwright download flows.',
                'sample_excerpt' => 'Chapter 1: Deterministic storage and signature checks.',
                'price' => '149000.00',
                'file_type' => FileType::PDF,
                'file_path' => $filePath,
                'file_size' => strlen($pdfBytes),
                'is_published' => true,
            ],
        );

        $order = Order::query()->updateOrCreate(
            ['order_number' => self::ORDER_NUMBER],
            [
                'user_id' => $customer->id,
                'total_amount' => $product->price,
                'status' => OrderStatus::PAID,
                'payment_method' => 'qris',
            ],
        );

        $orderItem = OrderItem::query()->updateOrCreate(
            [
                'order_id' => $order->id,
                'product_id' => $product->id,
            ],
            [
                'price' => $product->price,
            ],
        );

        Payment::query()->updateOrCreate(
            ['external_transaction_id' => 'E2E-TX-0001'],
            [
                'order_id' => $order->id,
                'payment_type' => 'qris',
                'gross_amount' => $product->price,
                'transaction_status' => PaymentStatus::SETTLEMENT,
                'raw_response' => ['status_code' => '200', 'transaction_status' => 'settlement'],
                'paid_at' => now(),
            ],
        );

        DownloadToken::query()->updateOrCreate(
            ['order_item_id' => $orderItem->id],
            [
                'expires_at' => now()->addDays(30),
                'download_count' => 0,
                'max_downloads' => 5,
            ],
        );
    }

    private function requireEnvPassword(string $envKey): string
    {
        $raw = $_ENV[$envKey] ?? getenv($envKey);
        if (! is_string($raw) || $raw === '') {
            throw new RuntimeException("Missing required environment variable: {$envKey}");
        }

        return $raw;
    }
}
