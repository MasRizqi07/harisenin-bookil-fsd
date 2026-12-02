<?php

declare(strict_types=1);

use App\Models\DownloadAttempt;
use App\Models\DownloadToken;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Models\WebhookNotification;
use Database\Seeders\E2ESeeder;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

it('forbids administrators from accessing customer invoice or download routes for another users order', function (): void {
    $customer = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->published()->create();
    $order = Order::factory()->paid()->create([
        'user_id' => $customer->id,
        'total_amount' => $product->price,
    ]);
    $item = OrderItem::factory()->for($order)->for($product)->create([
        'price' => $product->price,
    ]);
    $token = DownloadToken::factory()->for($item)->create();

    $signedUrl = URL::signedRoute('downloads.process', ['orderItem' => $item->id]);

    $this->actingAs($admin)
        ->get(route('orders.show', $order->order_number))
        ->assertForbidden();

    $this->actingAs($admin)
        ->get($signedUrl)
        ->assertForbidden();

    $deniedAttempt = DownloadAttempt::query()
        ->where('user_id', $admin->id)
        ->where('outcome', 'denied_owner')
        ->sole();

    expect($token->refresh()->download_count)->toBe(0)
        ->and($deniedAttempt->order_item_id)->toBeNull()
        ->and($deniedAttempt->requested_order_item_id)->toBe($item->id);
});

it('refuses to run E2ESeeder in production', function (): void {
    $originalEnv = app()->environment();
    $this->app->detectEnvironment(fn (): string => 'production');

    try {
        expect(fn () => (new E2ESeeder)->run())
            ->toThrow(RuntimeException::class, 'E2ESeeder cannot execute in the production environment.');
    } finally {
        $this->app->detectEnvironment(fn () => $originalEnv);
    }
});

it('refuses to run E2ESeeder when required password environment variables are missing', function (): void {
    $hadEnv = array_key_exists('E2E_ADMIN_PASSWORD', $_ENV);
    $prevEnv = $hadEnv ? $_ENV['E2E_ADMIN_PASSWORD'] : null;
    $prevProc = getenv('E2E_ADMIN_PASSWORD');

    unset($_ENV['E2E_ADMIN_PASSWORD']);
    putenv('E2E_ADMIN_PASSWORD');

    try {
        expect(fn () => (new E2ESeeder)->run())
            ->toThrow(RuntimeException::class, 'Missing required environment variable: E2E_ADMIN_PASSWORD');
    } finally {
        if ($hadEnv) {
            $_ENV['E2E_ADMIN_PASSWORD'] = $prevEnv;
        }
        if ($prevProc !== false) {
            putenv('E2E_ADMIN_PASSWORD='.$prevProc);
        }
    }
});

it('disables the simulator route by default and hides gateway secrets from serialized models and admin order listings', function (): void {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create();
    $product = Product::factory()->published()->create();
    $order = Order::factory()->paid()->create([
        'user_id' => $customer->id,
        'total_amount' => $product->price,
        'snap_token' => 'secret-snap-token-never-expose',
        'snap_redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/secret',
    ]);
    Payment::factory()->for($order)->create([
        'raw_response' => ['signature_key' => 'secret-midtrans-hash', 'transaction_status' => 'settlement'],
    ]);
    $webhook = WebhookNotification::query()->create([
        'order_id' => $order->id,
        'external_transaction_id' => 'TX-SEC-001',
        'event_key' => 'TX-SEC-001:settlement',
        'transaction_status' => 'settlement',
        'payload' => ['signature_key' => 'secret-webhook-sig'],
        'result' => 'processed',
    ]);

    expect(config('bookil.payment_simulator_enabled'))->toBeFalse()
        ->and(Route::has('dev.orders.simulate-paid'))->toBeFalse()
        ->and($order->toArray())->not->toHaveKeys(['snap_token', 'snap_redirect_url'])
        ->and($webhook->toArray())->not->toHaveKey('payload');

    $this->actingAs($customer)
        ->post('/dev/orders/'.$order->order_number.'/simulate-paid')
        ->assertNotFound();

    $this->actingAs($admin)
        ->get(route('admin.orders.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Orders/Index')
            ->has('orders.data', 1)
            ->missing('orders.data.0.snap_token')
            ->missing('orders.data.0.snap_redirect_url')
            ->missing('orders.data.0.payments.0.raw_response')
        );
});

it('hashes download query signatures with SHA-256 instead of logging raw signed URLs', function (): void {
    Storage::fake('local');
    config(['filesystems.private_disk' => 'local']);

    $customer = User::factory()->create();
    $product = Product::factory()->published()->create(['file_path' => 'ebooks/invariant.pdf']);
    Storage::disk('local')->put('ebooks/invariant.pdf', "%PDF-1.4\ninvariant\n");

    $order = Order::factory()->paid()->create([
        'user_id' => $customer->id,
        'total_amount' => $product->price,
    ]);
    $item = OrderItem::factory()->for($order)->for($product)->create([
        'price' => $product->price,
    ]);
    DownloadToken::factory()->for($item)->create();

    $signedUrl = URL::signedRoute('downloads.process', ['orderItem' => $item->id]);
    parse_str((string) parse_url($signedUrl, PHP_URL_QUERY), $query);
    $signature = (string) ($query['signature'] ?? '');

    $this->actingAs($customer)
        ->get($signedUrl)
        ->assertRedirect();

    $attempt = DownloadAttempt::query()
        ->where('order_item_id', $item->id)
        ->where('outcome', 'granted')
        ->sole();

    expect($signature)->not->toBeEmpty()
        ->and($attempt->order_item_id)->toBe($item->id)
        ->and($attempt->requested_order_item_id)->toBeNull()
        ->and($attempt->access_signature_hash)->toBe(hash('sha256', $signature))
        ->and($attempt->access_signature_hash)->toMatch('/^[a-f0-9]{64}$/')
        ->and($attempt->access_signature_hash)->not->toBe($signature);
});

it('records requested_order_item_id while keeping order_item_id null across all action-level denials', function (): void {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();

    $ownedItem = OrderItem::factory()->for(Order::factory()->for($owner)->paid())->create();
    DownloadToken::factory()->for($ownedItem)->create();

    $unpaidItem = OrderItem::factory()->for(Order::factory()->for($owner)->pending())->create();
    DownloadToken::factory()->for($unpaidItem)->create();

    $expiredItem = OrderItem::factory()->for(Order::factory()->for($owner)->paid())->create();
    DownloadToken::factory()->for($expiredItem)->create(['expires_at' => now()->subMinute()]);

    $exhaustedItem = OrderItem::factory()->for(Order::factory()->for($owner)->paid())->create();
    DownloadToken::factory()->for($exhaustedItem)->create(['download_count' => 5, 'max_downloads' => 5]);

    $missingItemId = 999999;

    $cases = [
        ['actor' => $intruder, 'targetId' => $ownedItem->id, 'status' => 403, 'outcome' => 'denied_owner'],
        ['actor' => $owner, 'targetId' => $unpaidItem->id, 'status' => 403, 'outcome' => 'denied_unpaid'],
        ['actor' => $owner, 'targetId' => $expiredItem->id, 'status' => 410, 'outcome' => 'denied_expired'],
        ['actor' => $owner, 'targetId' => $exhaustedItem->id, 'status' => 429, 'outcome' => 'denied_quota'],
        ['actor' => $owner, 'targetId' => $missingItemId, 'status' => 404, 'outcome' => 'denied_missing'],
    ];

    foreach ($cases as $case) {
        $signedUrl = URL::temporarySignedRoute(
            'downloads.process',
            now()->addMinutes(15),
            ['orderItem' => $case['targetId']],
        );

        $this->actingAs($case['actor'])
            ->get($signedUrl)
            ->assertStatus($case['status']);

        $attempt = DownloadAttempt::query()
            ->where('user_id', $case['actor']->id)
            ->where('outcome', $case['outcome'])
            ->sole();

        expect($attempt->order_item_id)->toBeNull()
            ->and($attempt->requested_order_item_id)->toBe($case['targetId']);
    }
});
