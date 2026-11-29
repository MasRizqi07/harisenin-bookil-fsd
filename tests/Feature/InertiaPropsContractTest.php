<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Category;
use App\Models\DownloadToken;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('verifies public catalog and product detail inertia prop contracts', function (): void {
    $category = Category::factory()->create(['is_active' => true]);
    $product = Product::factory()->for($category)->create([
        'is_published' => true,
        'sample_excerpt' => 'Chapter 1 excerpt',
    ]);

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Products/Index')
            ->where('auth.user', null)
            ->has('products.links')
            ->has('products.data', 1, fn (Assert $item) => $item
                ->where('id', $product->id)
                ->hasAll([
                    'id',
                    'category_id',
                    'title',
                    'slug',
                    'author',
                    'description',
                    'sample_excerpt',
                    'price',
                    'cover_image_path',
                    'file_type',
                    'file_size',
                    'is_published',
                    'category',
                    'created_at',
                    'updated_at',
                ])
                ->missing('file_path')
                ->whereType('price', 'string')
                ->whereType('file_size', 'integer')
                ->whereType('is_published', 'boolean')
            )
            ->has('categories', 1, fn (Assert $cat) => $cat
                ->hasAll(['id', 'name', 'slug'])
                ->where('id', $category->id)
            )
            ->has('filters', fn (Assert $filters) => $filters
                ->hasAll(['search', 'category', 'sort'])
            )
        );

    $this->get("/products/{$product->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Products/Show')
            ->has('product', fn (Assert $item) => $item
                ->where('id', $product->id)
                ->hasAll([
                    'id',
                    'category_id',
                    'title',
                    'slug',
                    'author',
                    'description',
                    'sample_excerpt',
                    'price',
                    'cover_image_path',
                    'file_type',
                    'file_size',
                    'is_published',
                    'category',
                    'created_at',
                    'updated_at',
                ])
                ->missing('file_path')
            )
        );
});

it('verifies customer dashboard and order detail inertia prop contracts', function (): void {
    $customer = User::factory()->create();
    $category = Category::factory()->create(['is_active' => true]);
    $product = Product::factory()->for($category)->create(['is_published' => true]);
    $order = Order::factory()->for($customer)->create([
        'status' => OrderStatus::PAID,
        'payment_method' => 'qris',
    ]);
    $orderItem = OrderItem::factory()->create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'price' => $product->price,
    ]);
    DownloadToken::factory()->create([
        'order_item_id' => $orderItem->id,
        'download_count' => 1,
        'max_downloads' => 5,
        'expires_at' => now()->addDays(20),
    ]);
    Payment::create([
        'order_id' => $order->id,
        'external_transaction_id' => 'CONTRACT-TX-100',
        'payment_type' => 'qris',
        'gross_amount' => $order->total_amount,
        'transaction_status' => PaymentStatus::SETTLEMENT,
        'raw_response' => ['status_code' => '200'],
        'paid_at' => now(),
    ]);

    $this->actingAs($customer)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('auth.user.id', $customer->id)
            ->missing('auth.user.password')
            ->has('library', 1, fn (Assert $item) => $item
                ->hasAll([
                    'id',
                    'order_id',
                    'product_id',
                    'price',
                    'created_at',
                    'updated_at',
                    'download_url',
                    'product',
                    'download_token',
                    'order',
                ])
                ->whereType('download_url', 'string')
                ->has('order', fn (Assert $ord) => $ord->hasAll(['id', 'order_number', 'updated_at']))
                ->has('download_token', fn (Assert $tok) => $tok->hasAll(['id', 'order_item_id', 'expires_at', 'download_count', 'max_downloads', 'created_at', 'updated_at']))
                ->missing('product.file_path')
            )
            ->has('orders.links')
            ->has('orders.data', 1, fn (Assert $ord) => $ord
                ->hasAll(['id', 'order_number', 'user_id', 'total_amount', 'status', 'payment_method', 'notes', 'created_at', 'updated_at', 'items', 'payments'])
                ->missing('snap_token')
                ->missing('snap_redirect_url')
            )
            ->has('stats', fn (Assert $stats) => $stats
                ->where('total_books', 1)
                ->where('total_orders', 1)
                ->where('active_downloads', 1)
            )
        );

    $this->actingAs($customer)
        ->get("/orders/{$order->order_number}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Orders/Show')
            ->hasAll([
                'order',
                'snapToken',
                'midtransClientKey',
                'midtransIsProduction',
                'paymentSimulatorEnabled',
            ])
            ->whereType('midtransClientKey', 'string')
            ->whereType('midtransIsProduction', 'boolean')
            ->whereType('paymentSimulatorEnabled', 'boolean')
            ->has('order', fn (Assert $ord) => $ord
                ->hasAll(['id', 'order_number', 'user_id', 'total_amount', 'status', 'payment_method', 'notes', 'created_at', 'updated_at', 'user', 'items', 'payments'])
                ->missing('snap_token')
                ->missing('snap_redirect_url')
                ->has('payments', 1, fn (Assert $pay) => $pay
                    ->hasAll(['id', 'order_id', 'external_transaction_id', 'payment_type', 'gross_amount', 'transaction_status', 'paid_at', 'created_at', 'updated_at'])
                    ->missing('raw_response')
                )
                ->has('items', 1, fn (Assert $item) => $item
                    ->hasAll(['id', 'order_id', 'product_id', 'price', 'created_at', 'updated_at', 'download_url', 'product', 'download_token'])
                    ->missing('product.file_path')
                )
            )
        );
});

it('verifies admin dashboard, order, and product form inertia prop contracts', function (): void {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create();
    $category = Category::factory()->create(['is_active' => true]);
    $product = Product::factory()->for($category)->create(['is_published' => true]);
    $order = Order::factory()->for($customer)->create([
        'status' => OrderStatus::PAID,
        'total_amount' => $product->price,
    ]);
    $item = OrderItem::factory()->create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'price' => $product->price,
    ]);
    DownloadToken::factory()->create(['order_item_id' => $item->id]);
    Payment::create([
        'order_id' => $order->id,
        'external_transaction_id' => 'CONTRACT-ADMIN-200',
        'payment_type' => 'bca_va',
        'gross_amount' => $order->total_amount,
        'transaction_status' => PaymentStatus::SETTLEMENT,
        'raw_response' => ['status_code' => '200'],
        'paid_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get('/admin/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Dashboard')
            ->has('metrics', fn (Assert $m) => $m
                ->hasAll(['gross_revenue', 'total_orders', 'paid_orders_count', 'active_products_count', 'customers_count'])
                ->whereType('gross_revenue', 'string')
                ->whereType('total_orders', 'integer')
                ->whereType('paid_orders_count', 'integer')
                ->whereType('active_products_count', 'integer')
                ->whereType('customers_count', 'integer')
            )
            ->has('recentTransactions', 1, fn (Assert $tx) => $tx
                ->hasAll(['id', 'order_number', 'user_id', 'total_amount', 'status', 'payment_method', 'notes', 'created_at', 'updated_at', 'user', 'items', 'payments'])
            )
            ->has('topProducts', 1, fn (Assert $top) => $top
                ->hasAll(['id', 'category_id', 'title', 'slug', 'author', 'description', 'sample_excerpt', 'price', 'cover_image_path', 'file_type', 'file_size', 'is_published', 'created_at', 'updated_at', 'sales_count'])
                ->missing('file_path')
            )
            ->has('dailyRevenue', 30, fn (Assert $pt) => $pt
                ->hasAll(['period', 'amount'])
                ->whereType('period', 'string')
                ->whereType('amount', 'string')
            )
            ->has('monthlyRevenue', 12, fn (Assert $pt) => $pt
                ->hasAll(['period', 'amount'])
                ->whereType('period', 'string')
                ->whereType('amount', 'string')
            )
            ->has('orderStatusBreakdown', fn (Assert $br) => $br
                ->hasAll(['pending', 'paid', 'failed', 'expired'])
            )
        );

    $this->actingAs($admin)
        ->get('/admin/orders')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Orders/Index')
            ->has('orders.links')
            ->has('orders.data', 1, fn (Assert $ord) => $ord
                ->hasAll(['id', 'order_number', 'user_id', 'total_amount', 'status', 'payment_method', 'notes', 'created_at', 'updated_at', 'user', 'items', 'payments'])
            )
            ->has('filters', fn (Assert $f) => $f->hasAll(['status', 'search']))
            ->where('statuses', ['pending', 'paid', 'failed', 'expired'])
        );

    $this->actingAs($admin)
        ->get("/admin/orders/{$order->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Orders/Show')
            ->has('order', fn (Assert $ord) => $ord
                ->hasAll(['id', 'order_number', 'user_id', 'total_amount', 'status', 'payment_method', 'notes', 'created_at', 'updated_at', 'user', 'items', 'payments'])
                ->has('payments', 1, fn (Assert $pay) => $pay
                    ->hasAll(['id', 'order_id', 'external_transaction_id', 'payment_type', 'gross_amount', 'transaction_status', 'raw_response', 'paid_at', 'created_at', 'updated_at'])
                )
            )
        );

    $this->actingAs($admin)
        ->get('/admin/products/create')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Products/Form')
            ->where('product', null)
            ->has('categories', 1, fn (Assert $cat) => $cat->hasAll(['id', 'name']))
        );

    $this->actingAs($admin)
        ->get("/admin/products/{$product->id}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Products/Form')
            ->has('product', fn (Assert $p) => $p
                ->where('id', $product->id)
                ->hasAll(['id', 'category_id', 'title', 'slug', 'author', 'description', 'sample_excerpt', 'price', 'cover_image_path', 'file_type', 'file_size', 'is_published', 'created_at', 'updated_at', 'category'])
                ->missing('file_path')
            )
            ->has('categories', 1, fn (Assert $cat) => $cat->hasAll(['id', 'name']))
        );
});
